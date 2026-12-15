const els = {
  storageStatus: document.getElementById('storage-status'),
  presetSelect: document.getElementById('preset-select'),
  presetSummary: document.getElementById('preset-summary'),
  baselineInput: document.getElementById('baseline-input'),
  candidateInput: document.getElementById('candidate-input'),
  baselineMeta: document.getElementById('baseline-meta'),
  candidateMeta: document.getElementById('candidate-meta'),
  btnFormat: document.getElementById('btn-format'),
  btnSwap: document.getElementById('btn-swap'),
  btnAnalyze: document.getElementById('btn-analyze'),
  errorBanner: document.getElementById('error-banner'),
  verdictStrip: document.getElementById('verdict-strip'),
  verdictGate: document.getElementById('verdict-gate'),
  verdictSemver: document.getElementById('verdict-semver'),
  verdictSummary: document.getElementById('verdict-summary'),
  countBreaking: document.getElementById('count-breaking'),
  countCaution: document.getElementById('count-caution'),
  countSafe: document.getElementById('count-safe'),
  countTotal: document.getElementById('count-total'),
  findingsBody: document.getElementById('findings-body'),
  prMarkdown: document.getElementById('pr-markdown'),
  btnCopyMd: document.getElementById('btn-copy-md'),
  historyMeta: document.getElementById('history-meta'),
  historyBody: document.getElementById('history-body'),
  filterButtons: Array.from(document.querySelectorAll('.seg-item')),
};

let presets = [];
let activePresetId = 'custom';
let lastDiffResult = null;
let activeFilter = 'all';

function showError(message) {
  if (!message) {
    els.errorBanner.hidden = true;
    els.errorBanner.textContent = '';
    return;
  }
  els.errorBanner.textContent = message;
  els.errorBanner.hidden = false;
}

function escapeHtml(text) {
  return String(text ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

function updateSpecMeta(spec, targetEl, fallback) {
  if (spec && spec.info) {
    const title = spec.info.title || 'Untitled API';
    const ver = spec.info.version || '0.0.0';
    targetEl.textContent = `${title} v${ver}`;
    return;
  }
  targetEl.textContent = fallback;
}

function loadPreset(presetId) {
  const found = presets.find((p) => p.id === presetId);
  if (!found) return;
  activePresetId = found.id;
  els.presetSummary.textContent = found.summary;
  els.baselineInput.value = JSON.stringify(found.baseline, null, 2);
  els.candidateInput.value = JSON.stringify(found.candidate, null, 2);
  updateSpecMeta(found.baseline, els.baselineMeta, 'Production contract');
  updateSpecMeta(found.candidate, els.candidateMeta, 'Proposed pull request');
  showError('');
}

function renderFindings() {
  if (!lastDiffResult) return;
  const rows = (lastDiffResult.changes || []).filter((item) => {
    if (activeFilter === 'all') return true;
    return item.severity === activeFilter;
  });

  if (rows.length === 0) {
    els.findingsBody.innerHTML =
      '<tr><td colspan="4" class="empty-cell">No findings match this severity filter.</td></tr>';
    return;
  }

  els.findingsBody.innerHTML = rows
    .map((item) => {
      const sevClass =
        item.severity === 'breaking'
          ? 'sev-breaking'
          : item.severity === 'caution'
            ? 'sev-caution'
            : 'sev-safe';
      return `
        <tr>
          <td><span class="sev-cell ${sevClass}">${escapeHtml(item.severity)}</span></td>
          <td>
            <span class="mono-path">${escapeHtml(item.location)}</span>
            <span class="rule-code">${escapeHtml(item.rule)}</span>
          </td>
          <td>${escapeHtml(item.message)}</td>
          <td class="fix-text">${escapeHtml(item.remediation)}</td>
        </tr>
      `;
    })
    .join('');
}

function renderDiffResult(data) {
  lastDiffResult = data;
  els.verdictStrip.setAttribute('data-verdict', data.verdict || '');
  els.verdictGate.textContent = data.verdict || 'UNKNOWN';
  els.verdictSemver.textContent = `Recommended SemVer: ${data.semverBump || 'PATCH'}`;
  els.verdictSummary.textContent = data.verdictSummary || '';

  const counts = data.counts || { breaking: 0, caution: 0, safe: 0 };
  els.countBreaking.textContent = String(counts.breaking ?? 0);
  els.countCaution.textContent = String(counts.caution ?? 0);
  els.countSafe.textContent = String(counts.safe ?? 0);
  els.countTotal.textContent = String(data.totalChanges ?? 0);

  els.prMarkdown.textContent = data.prMarkdown || '';
  renderFindings();
}

function renderHistory(audits, storageMode) {
  els.historyMeta.textContent =
    storageMode === 'postgres' ? 'Stored in PostgreSQL' : 'Local memory fallback';

  if (!audits || audits.length === 0) {
    els.historyBody.innerHTML =
      '<tr><td colspan="5" class="empty-cell">No persisted diff runs yet.</td></tr>';
    return;
  }

  els.historyBody.innerHTML = audits
    .map((row) => {
      const gateClass =
        row.verdict === 'BLOCK_MERGE'
          ? 'sev-breaking'
          : row.verdict === 'PASS_WITH_WARNINGS'
            ? 'sev-caution'
            : 'sev-safe';
      const versionRange = `${row.baselineVersion} -> ${row.candidateVersion}`;
      const breakdown = `${row.breakingCount} breaking, ${row.cautionCount} caution, ${row.safeCount} safe`;
      return `
        <tr>
          <td class="tabular">${escapeHtml(row.createdAt)}</td>
          <td>
            <span class="mono-path">${escapeHtml(row.apiTitle)}</span>
            <span class="rule-code">${escapeHtml(versionRange)}</span>
          </td>
          <td><span class="sev-cell ${gateClass}">${escapeHtml(row.verdict)}</span></td>
          <td class="tabular">${escapeHtml(row.semverBump)}</td>
          <td class="tabular">${escapeHtml(breakdown)}</td>
        </tr>
      `;
    })
    .join('');
}

async function fetchHealth() {
  try {
    const res = await fetch('/api/health');
    const data = await res.json();
    els.storageStatus.textContent =
      data.storageMode === 'postgres' ? 'Storage: PostgreSQL' : 'Storage: Memory fallback';
  } catch {
    els.storageStatus.textContent = 'Storage: Offline';
  }
}

async function fetchHistory() {
  try {
    const res = await fetch('/api/history');
    const data = await res.json();
    renderHistory(data.audits || [], data.storageMode || 'memory');
  } catch {
    els.historyBody.innerHTML =
      '<tr><td colspan="5" class="empty-cell">Unable to load audit history.</td></tr>';
  }
}

async function runAnalysis() {
  showError('');
  let baseline;
  let candidate;

  try {
    baseline = JSON.parse(els.baselineInput.value);
  } catch (err) {
    showError(`Baseline JSON syntax error: ${err.message}`);
    return;
  }

  try {
    candidate = JSON.parse(els.candidateInput.value);
  } catch (err) {
    showError(`Candidate JSON syntax error: ${err.message}`);
    return;
  }

  updateSpecMeta(baseline, els.baselineMeta, 'Production contract');
  updateSpecMeta(candidate, els.candidateMeta, 'Proposed pull request');

  els.btnAnalyze.disabled = true;
  els.btnAnalyze.textContent = 'Analyzing...';

  try {
    const res = await fetch('/api/diff', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        presetId: activePresetId,
        baseline,
        candidate,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      showError(data.error || 'Diff analysis failed.');
      return;
    }
    renderDiffResult(data);
    await fetchHistory();
  } catch (err) {
    showError(`Request failed: ${err.message}`);
  } finally {
    els.btnAnalyze.disabled = false;
    els.btnAnalyze.textContent = 'Analyze diff';
  }
}

function bindEvents() {
  els.presetSelect.addEventListener('change', async (e) => {
    loadPreset(e.target.value);
    await runAnalysis();
  });

  els.baselineInput.addEventListener('input', () => {
    activePresetId = 'custom';
  });

  els.candidateInput.addEventListener('input', () => {
    activePresetId = 'custom';
  });

  els.btnAnalyze.addEventListener('click', runAnalysis);

  els.btnFormat.addEventListener('click', () => {
    showError('');
    try {
      const b = JSON.parse(els.baselineInput.value);
      const c = JSON.parse(els.candidateInput.value);
      els.baselineInput.value = JSON.stringify(b, null, 2);
      els.candidateInput.value = JSON.stringify(c, null, 2);
    } catch (err) {
      showError(`Cannot format invalid JSON: ${err.message}`);
    }
  });

  els.btnSwap.addEventListener('click', () => {
    const tmp = els.baselineInput.value;
    els.baselineInput.value = els.candidateInput.value;
    els.candidateInput.value = tmp;
    activePresetId = 'custom';
  });

  els.filterButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeFilter = btn.dataset.filter || 'all';
      els.filterButtons.forEach((b) => {
        const active = b === btn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-selected', String(active));
      });
      renderFindings();
    });
  });

  els.btnCopyMd.addEventListener('click', async () => {
    const text = els.prMarkdown.textContent || '';
    if (!text) return;
    try {
      await navigator.clipboard.writeText(text);
      const prev = els.btnCopyMd.textContent;
      els.btnCopyMd.textContent = 'Copied';
      setTimeout(() => {
        els.btnCopyMd.textContent = prev;
      }, 1500);
    } catch {
      showError('Clipboard write was blocked by the browser.');
    }
  });
}

async function init() {
  bindEvents();
  await fetchHealth();

  try {
    const res = await fetch('/api/presets');
    const data = await res.json();
    presets = data.presets || [];
    els.presetSelect.innerHTML = presets
      .map((p) => `<option value="${escapeHtml(p.id)}">${escapeHtml(p.label)}</option>`)
      .join('');
    if (presets.length > 0) {
      loadPreset(presets[0].id);
      await runAnalysis();
    }
  } catch (err) {
    showError(`Failed to load presets: ${err.message}`);
    await fetchHistory();
  }
}

init();
