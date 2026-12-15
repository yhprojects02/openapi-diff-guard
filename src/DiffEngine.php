<?php

declare(strict_types=1);

namespace OpenApiDiffGuard;

final class DiffEngine
{
    private const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * @param array<string, mixed> $baseline
     * @param array<string, mixed> $candidate
     * @return array<string, mixed>
     */
    public function compare(array $baseline, array $candidate): array
    {
        $changes = [];

        $basePaths = is_array($baseline['paths'] ?? null) ? $baseline['paths'] : [];
        $candPaths = is_array($candidate['paths'] ?? null) ? $candidate['paths'] : [];

        foreach ($basePaths as $path => $baseItem) {
            if (!is_array($baseItem)) {
                continue;
            }
            $candItem = is_array($candPaths[$path] ?? null) ? $candPaths[$path] : null;

            foreach (self::HTTP_METHODS as $method) {
                if (!isset($baseItem[$method]) || !is_array($baseItem[$method])) {
                    continue;
                }
                $opLabel = strtoupper($method) . ' ' . $path;
                $baseOp = $baseItem[$method];

                if ($candItem === null || !isset($candItem[$method]) || !is_array($candItem[$method])) {
                    $changes[] = $this->change(
                        'breaking',
                        'endpoint_removed',
                        $opLabel,
                        'Endpoint was removed from the candidate contract.',
                        'Keep the route alive with deprecated: true until clients migrate.'
                    );
                    continue;
                }

                $candOp = $candItem[$method];

                $wasDeprecated = (bool)($baseOp['deprecated'] ?? false);
                $nowDeprecated = (bool)($candOp['deprecated'] ?? false);
                if (!$wasDeprecated && $nowDeprecated) {
                    $changes[] = $this->change(
                        'caution',
                        'endpoint_deprecated',
                        $opLabel,
                        'Endpoint was marked as deprecated.',
                        'Publish a sunset header and migration timeline for API consumers.'
                    );
                }

                $this->diffParameters($opLabel, $baseOp['parameters'] ?? [], $candOp['parameters'] ?? [], $changes);

                $baseReqSchema = $this->extractJsonSchema($baseOp['requestBody'] ?? null);
                $candReqSchema = $this->extractJsonSchema($candOp['requestBody'] ?? null);
                $baseReqRequired = (bool)($baseOp['requestBody']['required'] ?? false);
                $candReqRequired = (bool)($candOp['requestBody']['required'] ?? false);

                if (!$baseReqRequired && $candReqRequired) {
                    $changes[] = $this->change(
                        'breaking',
                        'request_body_now_required',
                        $opLabel . ' -> requestBody',
                        'Request body changed from optional to required.',
                        'Keep requestBody optional or provide server-side defaults.'
                    );
                }
                if ($baseReqSchema !== null || $candReqSchema !== null) {
                    $this->diffSchema(
                        $opLabel . ' -> requestBody',
                        $baseReqSchema ?? [],
                        $candReqSchema ?? [],
                        'request',
                        $changes
                    );
                }

                $this->diffResponses($opLabel, $baseOp['responses'] ?? [], $candOp['responses'] ?? [], $changes);
            }
        }

        foreach ($candPaths as $path => $candItem) {
            if (!is_array($candItem)) {
                continue;
            }
            $baseItem = is_array($basePaths[$path] ?? null) ? $basePaths[$path] : [];
            foreach (self::HTTP_METHODS as $method) {
                if (isset($candItem[$method]) && is_array($candItem[$method]) && !isset($baseItem[$method])) {
                    $changes[] = $this->change(
                        'safe',
                        'endpoint_added',
                        strtoupper($method) . ' ' . $path,
                        'New endpoint added without affecting existing callers.',
                        'Document in changelog under minor version features.'
                    );
                }
            }
        }

        $counts = ['breaking' => 0, 'caution' => 0, 'safe' => 0];
        foreach ($changes as $c) {
            $sev = $c['severity'];
            if (isset($counts[$sev])) {
                $counts[$sev]++;
            }
        }

        if ($counts['breaking'] > 0) {
            $verdict = 'BLOCK_MERGE';
            $semverBump = 'MAJOR';
            $verdictSummary = sprintf(
                'Blocked: %d breaking contract change(s) detected. Bump major version or restore backward compatibility.',
                $counts['breaking']
            );
        } elseif ($counts['caution'] > 0) {
            $verdict = 'PASS_WITH_WARNINGS';
            $semverBump = 'MINOR';
            $verdictSummary = sprintf(
                'Pass with warnings: 0 breaking changes, %d deprecation/caution notice(s) to communicate.',
                $counts['caution']
            );
        } else {
            $verdict = 'SAFE_TO_SHIP';
            $semverBump = $counts['safe'] > 0 ? 'MINOR' : 'PATCH';
            $verdictSummary = sprintf(
                'Safe to ship: %d backward-compatible addition(s) and 0 breaking changes.',
                $counts['safe']
            );
        }

        $apiTitle = (string)($candidate['info']['title'] ?? $baseline['info']['title'] ?? 'Untitled API');
        $baseVer = (string)($baseline['info']['version'] ?? '1.0.0');
        $candVer = (string)($candidate['info']['version'] ?? '1.0.1');

        return [
            'apiTitle' => $apiTitle,
            'baselineVersion' => $baseVer,
            'candidateVersion' => $candVer,
            'verdict' => $verdict,
            'semverBump' => $semverBump,
            'verdictSummary' => $verdictSummary,
            'counts' => $counts,
            'totalChanges' => count($changes),
            'changes' => $changes,
            'prMarkdown' => $this->buildPrMarkdown($apiTitle, $baseVer, $candVer, $verdict, $semverBump, $counts, $changes),
        ];
    }

    private function diffParameters(string $opLabel, array $baseParams, array $candParams, array &$changes): void
    {
        $baseMap = $this->indexParams($baseParams);
        $candMap = $this->indexParams($candParams);

        foreach ($baseMap as $key => $bp) {
            $location = $opLabel . ' -> param(' . $key . ')';
            if (!isset($candMap[$key])) {
                $changes[] = $this->change(
                    'breaking',
                    'parameter_removed',
                    $location,
                    'Existing parameter was removed.',
                    'Keep accepting the parameter safely or deprecate it first.'
                );
                continue;
            }
            $cp = $candMap[$key];
            $bReq = (bool)($bp['required'] ?? false);
            $cReq = (bool)($cp['required'] ?? false);
            if (!$bReq && $cReq) {
                $changes[] = $this->change(
                    'breaking',
                    'parameter_now_required',
                    $location,
                    'Parameter changed from optional to required.',
                    'Default missing values server-side instead of rejecting old clients.'
                );
            } elseif ($bReq && !$cReq) {
                $changes[] = $this->change(
                    'safe',
                    'parameter_relaxed_optional',
                    $location,
                    'Parameter relaxed from required to optional.',
                    'Backward compatible for all existing callers.'
                );
            }

            $bType = (string)($bp['schema']['type'] ?? '');
            $cType = (string)($cp['schema']['type'] ?? '');
            if ($bType !== '' && $cType !== '' && $bType !== $cType) {
                $changes[] = $this->change(
                    'breaking',
                    'parameter_type_changed',
                    $location,
                    sprintf('Parameter type changed from %s to %s.', $bType, $cType),
                    'Preserve the original wire type or introduce a new parameter name.'
                );
            }
        }

        foreach ($candMap as $key => $cp) {
            if (isset($baseMap[$key])) {
                continue;
            }
            $location = $opLabel . ' -> param(' . $key . ')';
            if ((bool)($cp['required'] ?? false)) {
                $changes[] = $this->change(
                    'breaking',
                    'required_parameter_added',
                    $location,
                    'New required parameter added; existing callers will fail validation.',
                    'Make the new parameter optional with a safe server default.'
                );
            } else {
                $changes[] = $this->change(
                    'safe',
                    'optional_parameter_added',
                    $location,
                    'New optional parameter added.',
                    'Backward compatible addition.'
                );
            }
        }
    }

    private function diffResponses(string $opLabel, array $baseResponses, array $candResponses, array &$changes): void
    {
        foreach ($baseResponses as $status => $baseResp) {
            if (!is_array($baseResp)) {
                continue;
            }
            $statusStr = (string)$status;
            if (!isset($candResponses[$statusStr]) || !is_array($candResponses[$statusStr])) {
                $sev = str_starts_with($statusStr, '2') ? 'breaking' : 'caution';
                $changes[] = $this->change(
                    $sev,
                    'response_status_removed',
                    $opLabel . ' -> response(' . $statusStr . ')',
                    sprintf('Response status %s was removed.', $statusStr),
                    'Avoid changing 2xx success status codes for existing consumers.'
                );
                continue;
            }
            $baseSchema = $this->extractJsonSchema($baseResp);
            $candSchema = $this->extractJsonSchema($candResponses[$statusStr]);
            if ($baseSchema !== null || $candSchema !== null) {
                $this->diffSchema(
                    $opLabel . ' -> response(' . $statusStr . ')',
                    $baseSchema ?? [],
                    $candSchema ?? [],
                    'response',
                    $changes
                );
            }
        }
    }

    private function diffSchema(
        string $path,
        array $base,
        array $cand,
        string $direction,
        array &$changes
    ): void {
        $bType = (string)($base['type'] ?? '');
        $cType = (string)($cand['type'] ?? '');
        if ($bType !== '' && $cType !== '' && $bType !== $cType) {
            $changes[] = $this->change(
                'breaking',
                $direction . '_type_changed',
                $path,
                sprintf('Schema type changed from %s to %s.', $bType, $cType),
                'Introduce a new field name rather than changing wire types in place.'
            );
            return;
        }

        $bNull = (bool)($base['nullable'] ?? false);
        $cNull = (bool)($cand['nullable'] ?? false);
        if ($direction === 'request' && $bNull && !$cNull) {
            $changes[] = $this->change(
                'breaking',
                'request_nullable_tightened',
                $path,
                'Request field no longer accepts null values.',
                'Continue accepting null and normalize server-side.'
            );
        } elseif ($direction === 'response' && !$bNull && $cNull) {
            $changes[] = $this->change(
                'breaking',
                'response_became_nullable',
                $path,
                'Response field can now return null, risking client null-pointer crashes.',
                'Return a non-null fallback value or bump major version.'
            );
        }

        if (!(bool)($base['deprecated'] ?? false) && (bool)($cand['deprecated'] ?? false)) {
            $changes[] = $this->change(
                'caution',
                'field_deprecated',
                $path,
                'Field was marked as deprecated.',
                'Keep populating the field until the deprecation window closes.'
            );
        }

        $bEnum = is_array($base['enum'] ?? null) ? array_map('strval', $base['enum']) : null;
        $cEnum = is_array($cand['enum'] ?? null) ? array_map('strval', $cand['enum']) : null;
        if ($bEnum !== null && $cEnum !== null) {
            $removed = array_values(array_diff($bEnum, $cEnum));
            $added = array_values(array_diff($cEnum, $bEnum));

            if (!empty($removed)) {
                $changes[] = $this->change(
                    $direction === 'request' ? 'breaking' : 'caution',
                    'enum_values_removed',
                    $path,
                    sprintf('Enum values removed: [%s].', implode(', ', $removed)),
                    'Keep legacy enum values accepted or map them to new equivalents.'
                );
            }
            if (!empty($added)) {
                $changes[] = $this->change(
                    $direction === 'response' ? 'caution' : 'safe',
                    'enum_values_added',
                    $path,
                    sprintf('Enum values added: [%s].', implode(', ', $added)),
                    $direction === 'response'
                        ? 'Ensure strict client enum parsers handle unknown values gracefully.'
                        : 'Backward-compatible enum expansion on request.'
                );
            }
        }

        $bProps = is_array($base['properties'] ?? null) ? $base['properties'] : [];
        $cProps = is_array($cand['properties'] ?? null) ? $cand['properties'] : [];
        $bReq = is_array($base['required'] ?? null) ? array_flip($base['required']) : [];
        $cReq = is_array($cand['required'] ?? null) ? array_flip($cand['required']) : [];

        foreach ($bProps as $prop => $bPropSchema) {
            if (!is_array($bPropSchema)) {
                continue;
            }
            $propPath = $path . '.' . $prop;
            if (!isset($cProps[$prop]) || !is_array($cProps[$prop])) {
                $changes[] = $this->change(
                    $direction === 'response' ? 'breaking' : 'caution',
                    $direction . '_field_removed',
                    $propPath,
                    sprintf('Field "%s" was removed from %s.', $prop, $direction),
                    $direction === 'response'
                        ? 'Keep returning this field until all clients stop reading it.'
                        : 'Verify old clients do not fail if strict unknown-field validation is enabled.'
                );
                continue;
            }

            if ($direction === 'request') {
                $wasReq = isset($bReq[$prop]);
                $nowReq = isset($cReq[$prop]);
                if (!$wasReq && $nowReq) {
                    $changes[] = $this->change(
                        'breaking',
                        'request_field_now_required',
                        $propPath,
                        sprintf('Request field "%s" changed from optional to required.', $prop),
                        'Supply a default value server-side instead of breaking older payloads.'
                    );
                } elseif ($wasReq && !$nowReq) {
                    $changes[] = $this->change(
                        'safe',
                        'request_field_relaxed',
                        $propPath,
                        sprintf('Request field "%s" relaxed from required to optional.', $prop),
                        'Safe backward-compatible relaxation.'
                    );
                }
            }

            $this->diffSchema($propPath, $bPropSchema, $cProps[$prop], $direction, $changes);
        }

        foreach ($cProps as $prop => $cPropSchema) {
            if (isset($bProps[$prop])) {
                continue;
            }
            $propPath = $path . '.' . $prop;
            if ($direction === 'request' && isset($cReq[$prop])) {
                $changes[] = $this->change(
                    'breaking',
                    'required_request_field_added',
                    $propPath,
                    sprintf('New required request field "%s" added.', $prop),
                    'Make this field optional or derive a default for older clients.'
                );
            } else {
                $changes[] = $this->change(
                    'safe',
                    $direction . '_field_added',
                    $propPath,
                    sprintf('New %s field "%s" added.', $direction === 'request' ? 'optional request' : 'response', $prop),
                    'Additive schema change; safe for existing consumers.'
                );
            }
        }

        if (isset($base['items'], $cand['items']) && is_array($base['items']) && is_array($cand['items'])) {
            $this->diffSchema($path . '[]', $base['items'], $cand['items'], $direction, $changes);
        }
    }

    private function indexParams(array $params): array
    {
        $out = [];
        foreach ($params as $p) {
            if (!is_array($p) || !isset($p['name'])) {
                continue;
            }
            $in = (string)($p['in'] ?? 'query');
            $out[$in . ':' . (string)$p['name']] = $p;
        }
        return $out;
    }

    private function extractJsonSchema(mixed $container): ?array
    {
        if (!is_array($container)) {
            return null;
        }
        $schema = $container['content']['application/json']['schema'] ?? null;
        return is_array($schema) ? $schema : null;
    }

    private function change(
        string $severity,
        string $rule,
        string $location,
        string $message,
        string $remediation
    ): array {
        return [
            'severity' => $severity,
            'rule' => $rule,
            'location' => $location,
            'message' => $message,
            'remediation' => $remediation,
        ];
    }

    private function buildPrMarkdown(
        string $apiTitle,
        string $baseVer,
        string $candVer,
        string $verdict,
        string $semverBump,
        array $counts,
        array $changes
    ): string {
        $lines = [
            sprintf('### OpenAPI Diff Guard: `%s` (`%s` -> `%s`)', $apiTitle, $baseVer, $candVer),
            '',
            sprintf(
                '- **Release Gate:** `%s` | **Recommended SemVer:** `%s`',
                $verdict,
                $semverBump
            ),
            sprintf(
                '- **Summary:** %d breaking, %d caution, %d safe',
                $counts['breaking'],
                $counts['caution'],
                $counts['safe']
            ),
            '',
            '| Severity | Location | Finding |',
            '| :--- | :--- | :--- |',
        ];

        foreach ($changes as $c) {
            $lines[] = sprintf(
                '| `%s` | `%s` | %s |',
                strtoupper($c['severity']),
                $c['location'],
                $c['message']
            );
        }

        return implode("\n", $lines);
    }
}
