
const API = '/api/v1';

const state = {
    analysis: null,
    activeTab: 'requirements',
    requirementFilter: 'all',
    editingRequirement: null,
    briefDraft: null,
    saving: false,
};

const $ = (selector) => document.querySelector(selector);

const elements = {
    request: $('#source-request'),
    analyse: $('#analyse-button'),
    count: $('#character-count'),
    error: $('#analysis-error'),
    landing: $('#new-analysis'),
    workspace: $('#analysis-workspace'),
    title: $('#analysis-title'),
    summary: $('#analysis-summary'),
    metrics: $('#analysis-metrics'),
    content: $('#tab-content'),
    tabs: document.querySelectorAll('.tab'),
    newRequest: $('#new-request-button'),
};

async function api(endpoint, options = {}) {
    const response = await fetch(`${API}${endpoint}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...options.headers,
        },
    });

    const payload = await response.json().catch(() => ({}));

    if (!response.ok) {
        const validationErrors = payload.errors
            ? Object.values(payload.errors).flat().join(' ')
            : null;

        throw new Error(
            validationErrors ||
            payload.message ||
            `Request failed (${response.status})`
        );
    }

    return payload.data;
}

function escapeHTML(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
}

function showError(message) {
    elements.error.textContent = message;
    elements.error.hidden = false;
}

function clearError() {
    elements.error.hidden = true;
    elements.error.textContent = '';
}

function setLoading(loading) {
    elements.analyse.disabled = loading;
    elements.analyse.querySelector('span:first-child').textContent =
        loading ? 'Analysing request...' : 'Analyse request';
}

elements.request.addEventListener('input', () => {
    elements.count.textContent =
        `${elements.request.value.length.toLocaleString()} / 30,000 characters`;
});

elements.analyse.addEventListener('click', async () => {
    const sourceRequest = elements.request.value.trim();

    clearError();

    if (sourceRequest.length < 10) {
        showError('Please provide a more detailed project request.');
        return;
    }

    setLoading(true);

    try {
        const analysis = await api('/analyses', {
            method: 'POST',
            body: JSON.stringify({
                source_request: sourceRequest,
            }),
        });

        await loadAnalysis(analysis.id);
    } catch (error) {
        showError(error.message);
    } finally {
        setLoading(false);
    }
});

async function loadAnalysis(id) {
    clearError();

    try {
        const analysis = await api(`/analyses/${id}`);

        state.analysis = analysis;
        state.activeTab = 'requirements';
        state.requirementFilter = 'all';
        state.editingRequirement = null;

        elements.landing.hidden = true;
        elements.workspace.hidden = false;

        renderWorkspace();
    } catch (error) {
        elements.landing.hidden = false;
        elements.workspace.hidden = true;
        showError(error.message);
    }
}

function renderWorkspace() {
    const analysis = state.analysis;

    if (!analysis) return;

    const requirements = analysis.requirements ?? [];

    const confirmed = requirements.filter(
        item => item.status === 'confirmed'
    ).length;

    const unclear = requirements.filter(
        item => item.status === 'unclear'
    ).length;

    const missing = requirements.filter(
        item => item.status === 'missing'
    ).length;

    elements.title.textContent = `Analysis #${analysis.id}`;
    elements.summary.textContent =
        analysis.result_summary || 'Analysis completed.';

    elements.metrics.innerHTML = `
        <div class="metric-card">
            <span>Total requirements</span>
            <strong>${requirements.length}</strong>
        </div>
        <div class="metric-card">
            <span>Confirmed</span>
            <strong>${confirmed}</strong>
        </div>
        <div class="metric-card">
            <span>Unclear</span>
            <strong>${unclear}</strong>
        </div>
        <div class="metric-card">
            <span>Missing</span>
            <strong>${missing}</strong>
        </div>
    `;

    elements.tabs.forEach(tab => {
        tab.classList.toggle(
            'active',
            tab.dataset.tab === state.activeTab
        );
    });

    renderActiveTab();
}

elements.tabs.forEach(tab => {
    tab.addEventListener('click', () => {
        state.activeTab = tab.dataset.tab;
        state.editingRequirement = null;

        renderWorkspace();
    });
});

function renderActiveTab() {
    const renderers = {
        requirements: renderRequirements,
        risks: renderRisks,
        questions: renderQuestions,
        brief: renderBrief,
    };

    renderers[state.activeTab]?.();
}

function renderRequirements() {
    const requirements = state.analysis.requirements ?? [];

    const filters = ['all', 'confirmed', 'unclear', 'missing'];

    const filtered = requirements.filter(item =>
        state.requirementFilter === 'all' ||
        item.status === state.requirementFilter
    );

    elements.content.innerHTML = `
        <div class="tab-panel">
            <div class="filter-row">
                ${filters.map(filter => `
                    <button
                        class="filter-button ${
                            state.requirementFilter === filter ? 'active' : ''
                        }"
                        data-filter="${filter}"
                    >
                        ${filter.toUpperCase()}
                    </button>
                `).join('')}
            </div>

            ${filtered.length ? filtered.map(item =>
                renderRequirementCard(item)
            ).join('') : `
                <div class="empty-state">
                    No requirements found in this category.
                </div>
            `}
        </div>
    `;

    elements.content.querySelectorAll('[data-filter]').forEach(button => {
        button.addEventListener('click', () => {
            state.requirementFilter = button.dataset.filter;
            renderRequirements();
        });
    });

    elements.content.querySelectorAll('[data-edit-requirement]').forEach(button => {
        button.addEventListener('click', () => {
            state.editingRequirement = Number(
                button.dataset.editRequirement
            );

            renderRequirements();
        });
    });

    elements.content.querySelectorAll('[data-cancel-edit]').forEach(button => {
        button.addEventListener('click', () => {
            state.editingRequirement = null;
            renderRequirements();
        });
    });

    elements.content.querySelectorAll('[data-save-requirement]').forEach(button => {
        button.addEventListener('click', () => {
            saveRequirement(Number(button.dataset.saveRequirement));
        });
    });
}

function renderRequirementCard(item) {
    const editing = state.editingRequirement === item.id;

    if (editing) {
        return `
            <article class="requirement-card">
                <div class="card-meta">EDIT REQUIREMENT #${item.id}</div>

                <label>Description</label>
                <textarea
                    id="requirement-description"
                    class="editor-field"
                >${escapeHTML(item.description)}</textarea>

                <label>Status</label>
                <select id="requirement-status" class="editor-field">
                    ${['confirmed', 'unclear', 'missing'].map(status => `
                        <option value="${status}" ${
                            item.status === status ? 'selected' : ''
                        }>
                            ${status}
                        </option>
                    `).join('')}
                </select>

                <label>Rationale</label>
                <textarea
                    id="requirement-rationale"
                    class="editor-field"
                >${escapeHTML(item.rationale)}</textarea>

                <div class="card-actions">
                    <button data-save-requirement="${item.id}">Save changes</button>
                    <button data-cancel-edit>Cancel</button>
                </div>
            </article>
        `;
    }

    return `
        <article class="requirement-card">
            <div class="card-meta">
                <span class="status-label status-${escapeHTML(item.status)}">
                    ${escapeHTML(item.status)}
                </span>
                <span>REQ-${String(item.id).padStart(3, '0')}</span>
            </div>

            <h3>${escapeHTML(item.description)}</h3>

            <p>
                <strong>Source:</strong>
                "${escapeHTML(item.source_phrase || 'Not available')}"
            </p>

            <p>${escapeHTML(item.rationale || '')}</p>

            ${item.evidence?.length ? `
                <details>
                    <summary class="card-meta">View evidence</summary>
                    ${item.evidence.map(evidence => `
                        <p>${escapeHTML(evidence.source_phrase)}</p>
                        <p>${escapeHTML(evidence.context)}</p>
                    `).join('')}
                </details>
            ` : ''}

            <div class="card-actions">
                <button data-edit-requirement="${item.id}">
                    Edit requirement
                </button>
            </div>
        </article>
    `;
}

async function saveRequirement(id) {
    const requirement = state.analysis.requirements.find(
        item => item.id === id
    );

    if (!requirement) return;

    const description = $('#requirement-description').value.trim();
    const status = $('#requirement-status').value;
    const rationale = $('#requirement-rationale').value.trim();

    if (description.length < 3 || description.length > 5000) {
        alert('Description must contain 3–5000 characters.');
        return;
    }

    try {
        const updated = await api(`/requirements/${id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                description,
                status,
                rationale,
            }),
        });

        Object.assign(requirement, updated);

        state.editingRequirement = null;
        renderWorkspace();
    } catch (error) {
        alert(error.message);
    }
}

function renderRisks() {
    const risks = state.analysis.risk_assessments ?? [];

    elements.content.innerHTML = `
        <div class="tab-panel">
            ${risks.length ? risks.map(risk => {
                const requirement = state.analysis.requirements.find(
                    item => item.id === risk.requirement_id
                );

                return `
                    <article class="risk-card">
                        <div class="card-meta">
                            <span class="status-${escapeHTML(risk.level)}">
                                ${escapeHTML(risk.level)} risk
                            </span>
                            <span>Score: ${escapeHTML(risk.score)}/100</span>
                        </div>

                        <h3>${escapeHTML(requirement?.description || 'Project-wide risk')}</h3>

                        <p>${escapeHTML(risk.explanation)}</p>

                        <p>
                            <strong>Mitigation:</strong>
                            ${escapeHTML(risk.mitigation)}
                        </p>
                    </article>
                `;
            }).join('') : `
                <div class="empty-state">No risk assessments available.</div>
            `}
        </div>
    `;
}

function renderQuestions() {
    const questions = state.analysis.clarification_questions ?? [];

    elements.content.innerHTML = `
        <div class="tab-panel">
            ${questions.length ? questions.map(question => {
                const requirement = state.analysis.requirements.find(
                    item => item.id === question.requirement_id
                );

                return `
                    <article class="question-card">
                        <div class="card-meta">
                            <span>PRIORITY ${escapeHTML(question.priority)}</span>
                            <span>${escapeHTML(question.status)}</span>
                        </div>

                        <h3>${escapeHTML(question.question)}</h3>

                        <p>${escapeHTML(question.rationale)}</p>

                        <div class="card-meta">
                            Linked requirement:
                            ${escapeHTML(
                                requirement?.description || 'Project-wide'
                            )}
                        </div>
                    </article>
                `;
            }).join('') : `
                <div class="empty-state">No clarification questions available.</div>
            `}
        </div>
    `;
}

function renderBrief() {
    const brief = state.analysis.brief;

    if (!brief) {
        elements.content.innerHTML = `
            <div class="tab-panel empty-state">
                <p>No project brief has been generated yet.</p>
                <button id="generate-brief" class="action-button">
                    Generate project brief
                </button>
            </div>
        `;

        $('#generate-brief').addEventListener('click', generateBrief);
        return;
    }

    const content = state.briefDraft ?? structuredClone(brief.content ?? {});

    elements.content.innerHTML = `
        <div class="tab-panel">
            <div class="card-meta">
                BRIEF VERSION ${escapeHTML(brief.version)}
            </div>

            <div class="brief-editor">
                <label>Project overview</label>
                <textarea
                    id="brief-overview"
                    class="editor-field"
                >${escapeHTML(content.project_overview || '')}</textarea>

                <label>Objectives (one per line)</label>
                <textarea
                    id="brief-objectives"
                    class="editor-field"
                >${escapeHTML((content.objectives || []).join('\n'))}</textarea>

                <button id="save-brief" class="action-button">
                    Save brief
                </button>
            </div>
        </div>
    `;

    $('#save-brief').addEventListener('click', saveBrief);
}

async function generateBrief() {
    try {
        const brief = await api(
            `/analyses/${state.analysis.id}/brief`,
            { method: 'POST' }
        );

        state.analysis.brief = brief;
        state.briefDraft = structuredClone(brief.content ?? {});

        renderBrief();
    } catch (error) {
        alert(error.message);
    }
}

async function saveBrief() {
    const brief = state.analysis.brief;

    if (!brief || state.saving) return;

    const content = {
        project_overview: $('#brief-overview').value,
        objectives: $('#brief-objectives').value
            .split('\n')
            .map(item => item.trim())
            .filter(Boolean),
    };

    state.saving = true;

    try {
        const updated = await api(`/briefs/${brief.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ content }),
        });

        state.analysis.brief = updated;
        state.briefDraft = structuredClone(updated.content ?? {});

        renderBrief();
    } catch (error) {
        alert(error.message);
    } finally {
        state.saving = false;
    }
}

elements.newRequest.addEventListener('click', () => {
    state.analysis = null;
    state.briefDraft = null;
    elements.request.value = '';

    elements.workspace.hidden = true;
    elements.landing.hidden = false;

    clearError();
});

