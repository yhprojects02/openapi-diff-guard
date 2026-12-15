<?php

declare(strict_types=1);

namespace OpenApiDiffGuard;

use PDO;
use Throwable;

final class Store
{
    private ?PDO $pdo = null;
    private string $storageMode = 'memory';
    private string $schema = 'openapi_diff_guard';
    private string $fallbackFile;

    public function __construct(?string $databaseUrl, string $migrationPath)
    {
        $this->fallbackFile = sys_get_temp_dir() . '/openapi_diff_guard_runs.json';

        if ($databaseUrl !== null && trim($databaseUrl) !== '') {
            $this->connectPostgres($databaseUrl, $migrationPath);
        }

        if ($this->storageMode === 'memory' && !file_exists($this->fallbackFile)) {
            $this->seedFallback();
        }
    }

    public function storageMode(): string
    {
        return $this->storageMode;
    }

    public function schemaName(): string
    {
        return $this->schema;
    }

    /**
     * @param array<string, mixed> $result
     */
    public function saveAudit(string $presetId, array $result): void
    {
        $counts = $result['counts'] ?? ['breaking' => 0, 'caution' => 0, 'safe' => 0];
        $summaryJson = json_encode([
            'verdictSummary' => $result['verdictSummary'] ?? '',
            'totalChanges' => $result['totalChanges'] ?? 0,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO openapi_diff_guard.diff_audits
                    (preset_id, api_title, baseline_version, candidate_version, verdict, semver_bump,
                     breaking_count, caution_count, safe_count, summary_json)
                    VALUES (:preset_id, :api_title, :base_ver, :cand_ver, :verdict, :semver,
                            :breaking, :caution, :safe, :summary_json)'
                );
                $stmt->execute([
                    ':preset_id' => $presetId,
                    ':api_title' => (string)$result['apiTitle'],
                    ':base_ver' => (string)$result['baselineVersion'],
                    ':cand_ver' => (string)$result['candidateVersion'],
                    ':verdict' => (string)$result['verdict'],
                    ':semver' => (string)$result['semverBump'],
                    ':breaking' => (int)$counts['breaking'],
                    ':caution' => (int)$counts['caution'],
                    ':safe' => (int)$counts['safe'],
                    ':summary_json' => $summaryJson ?: '{}',
                ]);
                return;
            } catch (Throwable $e) {
                error_log('[store] PostgreSQL insert failed: ' . $e->getMessage());
            }
        }

        $runs = $this->readFallback();
        $nextId = empty($runs) ? 1 : ((int)$runs[0]['id'] + 1);
        array_unshift($runs, [
            'id' => $nextId,
            'presetId' => $presetId,
            'apiTitle' => (string)$result['apiTitle'],
            'baselineVersion' => (string)$result['baselineVersion'],
            'candidateVersion' => (string)$result['candidateVersion'],
            'verdict' => (string)$result['verdict'],
            'semverBump' => (string)$result['semverBump'],
            'breakingCount' => (int)$counts['breaking'],
            'cautionCount' => (int)$counts['caution'],
            'safeCount' => (int)$counts['safe'],
            'createdAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
        $runs = array_slice($runs, 0, 25);
        file_put_contents($this->fallbackFile, json_encode($runs, JSON_PRETTY_PRINT));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRecentAudits(int $limit = 12): array
    {
        $limit = max(1, min($limit, 50));

        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->prepare(
                    "SELECT id, preset_id, api_title, baseline_version, candidate_version, verdict,
                            semver_bump, breaking_count, caution_count, safe_count,
                            to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS created_at
                     FROM openapi_diff_guard.diff_audits
                     ORDER BY created_at DESC
                     LIMIT :lim"
                );
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                return array_map(static fn (array $r): array => [
                    'id' => (int)$r['id'],
                    'presetId' => (string)$r['preset_id'],
                    'apiTitle' => (string)$r['api_title'],
                    'baselineVersion' => (string)$r['baseline_version'],
                    'candidateVersion' => (string)$r['candidate_version'],
                    'verdict' => (string)$r['verdict'],
                    'semverBump' => (string)$r['semver_bump'],
                    'breakingCount' => (int)$r['breaking_count'],
                    'cautionCount' => (int)$r['caution_count'],
                    'safeCount' => (int)$r['safe_count'],
                    'createdAt' => (string)$r['created_at'],
                ], $rows);
            } catch (Throwable $e) {
                error_log('[store] PostgreSQL select failed: ' . $e->getMessage());
            }
        }

        return array_slice($this->readFallback(), 0, $limit);
    }

    private function connectPostgres(string $databaseUrl, string $migrationPath): void
    {
        try {
            $parts = parse_url($databaseUrl);
            if (!is_array($parts) || !isset($parts['host'], $parts['path'])) {
                return;
            }
            $host = $parts['host'];
            $port = $parts['port'] ?? 5432;
            $dbname = ltrim($parts['path'], '/');
            $user = isset($parts['user']) ? urldecode($parts['user']) : '';
            $pass = isset($parts['pass']) ? urldecode($parts['pass']) : '';
            parse_str($parts['query'] ?? '', $query);
            $sslmode = (string)($query['sslmode'] ?? 'require');

            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=4',
                $host,
                $port,
                $dbname,
                $sslmode
            );

            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            if (is_file($migrationPath)) {
                $sql = file_get_contents($migrationPath);
                if ($sql !== false && trim($sql) !== '') {
                    $pdo->exec($sql);
                }
            }

            $this->pdo = $pdo;
            $this->storageMode = 'postgres';
        } catch (Throwable $e) {
            error_log('[store] PostgreSQL unavailable, using memory fallback: ' . $e->getMessage());
            $this->pdo = null;
            $this->storageMode = 'memory';
        }
    }

    private function readFallback(): array
    {
        if (!is_file($this->fallbackFile)) {
            return [];
        }
        $raw = file_get_contents($this->fallbackFile);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    private function seedFallback(): void
    {
        $engine = new DiffEngine();
        $first = Presets::all()[0];
        $res = $engine->compare($first['baseline'], $first['candidate']);
        $this->saveAudit($first['id'], $res);
    }
}
