
const form = document.querySelector('#analysisForm');
const input = document.querySelector('#projectRequest');
const counter = document.querySelector('#characterCount');
const submitButton = document.querySelector('#analyseButton');
const statusMessage = document.querySelector('#statusMessage');
const resultPanel = document.querySelector('#analysisResult');

const MAX_LENGTH = 30000;

const briefGenerationSection = document.querySelector('#briefGenerationSection');
const generateBriefButton = document.querySelector('#generateBriefButton');
const briefSection = document.querySelector('#briefSection');
const briefEditor = document.querySelector('#briefEditor');
const briefVersion = document.querySelector('#briefVersion');
const saveBriefButton = document.querySelector('#saveBriefButton');
const validateBriefButton = document.querySelector('#validateBriefButton');
const briefStatus = document.querySelector('#briefStatus');

const validationSection = document.querySelector('#validationSection');
const validationSummary = document.querySelector('#validationSummary');
const validationIssues = document.querySelector('#validationIssues');
const validationWarnings = document.querySelector('#validationWarnings');

let currentAnalysisId = null;
let currentBriefId = null;
let currentBriefContent = null;
let currentBriefVersion = null;

// Snapshot of the last server-confirmed brief content.
let savedBriefSnapshot = null;

// --------------------------------------------------
// INPUT AND HELPERS
// --------------------------------------------------

input.addEventListener('input', () => {
    counter.textContent = input.value.length.toLocaleString();
    submitButton.disabled = !input.value.trim();
});

function showStatus(message) {
    if (statusMessage) {
        statusMessage.textContent = message;
        statusMessage.classList.remove('hidden');
    }
}

function showBriefStatus(message) {
    showStatus(message);

    if (briefStatus) {
        briefStatus.textContent = message;
        briefStatus.classList.remove('hidden');
    }

    console.info('[Spectacles Brief]', message);
}

function unwrap(payload) {
    return payload?.data ?? payload;
}

async function request(url, options = {}) {
    const response = await fetch(url, {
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
            : '';

        throw new Error(
            payload.message ||
            validationErrors ||
            `Request failed (${response.status})`
        );
    }

    return payload;
}

function createElement(tag, className = '', text = '') {
    const element = document.createElement(tag);

    if (className) {
        element.className = className;
    }

    element.textContent = text;

    return element;
}

// --------------------------------------------------
// ANALYSIS POLLING
// --------------------------------------------------

async function pollAnalysis(id) {
    const maxAttempts = 90;

    for (let attempt = 0; attempt < maxAttempts; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 2000));

        const payload = await request(`/api/v1/analyses/${id}`);
        const analysis = unwrap(payload);

        if (analysis.status === 'completed') {
            return analysis;
        }

        if (analysis.status === 'failed') {
            throw new Error(
                analysis.error_message ||
                analysis.message ||
                'Analysis failed. Please try again.'
            );
        }

        showStatus(
            `Analysing your request... ${Math.min(
                Math.round(((attempt + 1) / maxAttempts) * 100),
                99
            )}%`
        );
    }

    throw new Error(
        'Analysis is taking longer than expected. Please check again.'
    );
}

// --------------------------------------------------
// ANALYSIS RENDERING
// --------------------------------------------------

function renderRequirements(analysis) {
    const requirements = analysis.requirements || [];

    document.querySelector('#resultSummary').textContent =
        analysis.result_summary || analysis.summary || 'Analysis completed.';

    document.querySelector('#requirementCount').textContent =
        requirements.length;

    const groups = {
        confirmed: document.querySelector('#confirmedList'),
        unclear: document.querySelector('#unclearList'),
        missing: document.querySelector('#missingList'),
    };

    Object.values(groups).forEach(element => element.replaceChildren());

    requirements.forEach(requirement => {
        const target = groups[requirement.status];

        if (!target) return;

        const item = createElement(
            'div',
            'rounded-lg border border-[#27282C] bg-[#131416] p-3'
        );

        item.appendChild(
            createElement(
                'p',
                'text-sm text-[#F1F1F3]',
                requirement.description
            )
        );

        if (requirement.source_phrase) {
            item.appendChild(
                createElement(
                    'p',
                    'mt-2 text-xs text-[#929399]',
                    `Evidence: "${requirement.source_phrase}"`
                )
            );
        }

        target.appendChild(item);
    });

    return requirements;
}

function renderRisks(analysis, requirements) {
    const risks = analysis.risk_assessments || [];
    const container = document.querySelector('#riskList');

    container.replaceChildren();

    document.querySelector('#riskCount').textContent =
        `${risks.length} risks`;

    const requirementMap = new Map(
        requirements.map(requirement => [
            requirement.id,
            requirement.description,
        ])
    );

    if (!risks.length) {
        container.appendChild(
            createElement(
                'p',
                'text-sm text-[#929399]',
                'No risks were identified.'
            )
        );

        return;
    }

    const severityStyles = {
        critical: 'border-l-[#E47777]',
        high: 'border-l-[#E47777]',
        medium: 'border-l-[#E9B85B]',
        low: 'border-l-[#C5F36A]',
    };

    risks.forEach(risk => {
        const level = String(risk.level || 'unknown').toLowerCase();

        const card = createElement(
            'article',
            `rounded-lg border border-[#27282C] border-l-[3px] bg-[#131416] p-4 ${
                severityStyles[level] || 'border-l-[#929399]'
            }`
        );

        const header = createElement(
            'div',
            'mb-3 flex items-center justify-between gap-3'
        );

        header.appendChild(
            createElement(
                'span',
                'text-xs font-semibold uppercase tracking-wider text-[#F1F1F3]',
                `${level} risk`
            )
        );

        header.appendChild(
            createElement(
                'span',
                'text-xs text-[#929399]',
                `Score: ${risk.score ?? 'N/A'}`
            )
        );

        card.appendChild(header);

        const relatedRequirement = requirementMap.get(risk.requirement_id);

        if (relatedRequirement) {
            card.appendChild(
                createElement(
                    'p',
                    'mb-3 text-xs text-[#929399]',
                    `Related requirement: ${relatedRequirement}`
                )
            );
        }

        card.appendChild(
            createElement(
                'p',
                'text-sm leading-6 text-[#F1F1F3]',
                risk.explanation || 'No explanation provided.'
            )
        );

        const mitigation = createElement(
            'div',
            'mt-4 border-t border-[#27282C] pt-3'
        );

        mitigation.appendChild(
            createElement(
                'p',
                'mb-1 text-[10px] font-semibold uppercase tracking-wider text-[#C5F36A]',
                'Suggested mitigation'
            )
        );

        mitigation.appendChild(
            createElement(
                'p',
                'text-xs leading-5 text-[#929399]',
                risk.mitigation || 'No mitigation provided.'
            )
        );

        card.appendChild(mitigation);
        container.appendChild(card);
    });
}

function renderQuestions(analysis, requirements) {
    const questions = analysis.clarification_questions || [];
    const container = document.querySelector('#questionList');

    container.replaceChildren();

    document.querySelector('#questionCount').textContent =
        `${questions.length} questions`;

    const requirementMap = new Map(
        requirements.map(requirement => [
            requirement.id,
            requirement.description,
        ])
    );

    if (!questions.length) {
        container.appendChild(
            createElement(
                'p',
                'text-sm text-[#929399]',
                'No clarification questions were generated.'
            )
        );

        return;
    }

    questions.forEach((question, index) => {
        const card = createElement(
            'article',
            'rounded-lg border border-[#27282C] bg-[#131416] p-4 sm:p-5'
        );

        const header = createElement(
            'div',
            'mb-3 flex flex-wrap items-center justify-between gap-3'
        );

        header.appendChild(
            createElement(
                'span',
                'text-[10px] tracking-widest text-[#C5F36A]',
                `QUESTION / ${String(index + 1).padStart(2, '0')}`
            )
        );

        const priority = Number(question.priority);

        const priorityLabel = priority === 1
            ? 'High priority'
            : priority === 2
                ? 'Medium priority'
                : `Priority ${question.priority ?? 'N/A'}`;

        header.appendChild(
            createElement(
                'span',
                'rounded-md border border-[#414256] px-2 py-1 text-[10px] text-[#E9B85B]',
                priorityLabel
            )
        );

        card.appendChild(header);

        card.appendChild(
            createElement(
                'h3',
                'text-sm font-medium leading-6 text-[#F1F1F3]',
                question.question
            )
        );

        card.appendChild(
            createElement(
                'p',
                'mt-3 text-xs leading-5 text-[#929399]',
                question.rationale || 'No additional context provided.'
            )
        );

        const relatedRequirement = requirementMap.get(
            question.requirement_id
        );

        if (relatedRequirement) {
            card.appendChild(
                createElement(
                    'p',
                    'mt-3 border-t border-[#27282C] pt-3 text-xs text-[#777982]',
                    `Related requirement: ${relatedRequirement}`
                )
            );
        }

        container.appendChild(card);
    });
}

function renderAnalysis(analysis) {
    currentAnalysisId = analysis.id;

    currentBriefId = null;
    currentBriefContent = null;
    currentBriefVersion = null;
    savedBriefSnapshot = null;

    if (saveBriefButton) {
        saveBriefButton.disabled = true;
    }

    resultPanel.classList.remove('hidden');
    briefGenerationSection?.classList.remove('hidden');
    briefSection?.classList.add('hidden');
    validationSection?.classList.add('hidden');

    const requirements = renderRequirements(analysis);

    renderRisks(analysis, requirements);
    renderQuestions(analysis, requirements);

    showStatus('Analysis completed successfully. You can now generate the brief.');

    resultPanel.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}

// --------------------------------------------------
// BRIEF EDITOR
// --------------------------------------------------

function formatFieldValue(value) {
    if (Array.isArray(value)) {
        return value.map(item => {
            if (typeof item === 'object' && item !== null) {
                return JSON.stringify(item);
            }

            return String(item ?? '');
        }).join('\n');
    }

    if (typeof value === 'object' && value !== null) {
        return JSON.stringify(value, null, 2);
    }

    return String(value ?? '');
}

function parseFieldValue(value, originalValue, path = '') {
    const lines = value
        .split('\n')
        .map(line => line.trim())
        .filter(Boolean);

    if (path === 'risks') {
        return lines.map((line, index) => {
            let parsed;

            try {
                parsed = JSON.parse(line);
            } catch {
                throw new Error(
                    `Invalid JSON in risk entry ${index + 1}.`
                );
            }

            if (
                typeof parsed !== 'object' ||
                parsed === null ||
                Array.isArray(parsed)
            ) {
                throw new Error(
                    `Risk entry ${index + 1} must be a JSON object.`
                );
            }

            return parsed;
        });
    }

    if (Array.isArray(originalValue)) {
        const containsObjects = originalValue.some(
            item => typeof item === 'object' && item !== null
        );

        if (containsObjects) {
            return lines.map((line, index) => {
                try {
                    const parsed = JSON.parse(line);

                    if (
                        typeof parsed !== 'object' ||
                        parsed === null ||
                        Array.isArray(parsed)
                    ) {
                        throw new Error();
                    }

                    return parsed;
                } catch {
                    throw new Error(
                        `Invalid JSON in ${path} entry ${index + 1}.`
                    );
                }
            });
        }

        return lines;
    }

    if (typeof originalValue === 'object' && originalValue !== null) {
        try {
            const parsed = JSON.parse(value);

            if (
                typeof parsed !== 'object' ||
                parsed === null ||
                Array.isArray(parsed)
            ) {
                throw new Error();
            }

            return parsed;
        } catch {
            throw new Error(
                `Please enter valid JSON for ${path}.`
            );
        }
    }

    return value;
}

function setNestedValue(object, path, value) {
    const keys = path.split('.');
    let current = object;

    keys.forEach((key, index) => {
        if (index === keys.length - 1) {
            current[key] = value;
            return;
        }

        current = current[key];
    });
}

// --------------------------------------------------
// STRUCTURED RISK EDITOR
// --------------------------------------------------

function createRiskEditor(risks) {
    const wrapper = createElement('div', 'space-y-4');
    wrapper.dataset.riskEditor = 'true';

    risks.forEach((risk, index) => {
        const card = createElement(
            'div',
            'space-y-3 rounded-lg border border-[#27282C] bg-[#0B0C0E] p-4'
        );

        card.appendChild(
            createElement(
                'p',
                'text-xs font-semibold uppercase tracking-wider text-[#C5F36A]',
                `Risk ${index + 1}`
            )
        );

        const fields = [
            ['Risk description', 'risk', risk.risk || risk.explanation || ''],
            ['Severity', 'level', risk.level || 'medium'],
            ['Mitigation', 'mitigation', risk.mitigation || ''],
        ];

        fields.forEach(([label, key, value]) => {
            const field = createElement('div', 'space-y-1');

            field.appendChild(
                createElement(
                    'label',
                    'block text-xs text-[#929399]',
                    label
                )
            );

            if (key === 'level') {
                const select = document.createElement('select');

                select.className =
                    'w-full rounded-lg border border-[#27282C] bg-[#131416] p-2 text-sm text-[#F1F1F3]';

                ['critical', 'high', 'medium', 'low'].forEach(level => {
                    const option = document.createElement('option');

                    option.value = level;
                    option.textContent = level.toUpperCase();
                    option.selected = level === value;

                    select.appendChild(option);
                });

                select.dataset.riskKey = key;
                field.appendChild(select);
            } else {
                const textarea = document.createElement('textarea');

                textarea.className =
                    'min-h-20 w-full rounded-lg border border-[#27282C] bg-[#131416] p-3 text-sm text-[#F1F1F3]';

                textarea.value = value;
                textarea.dataset.riskKey = key;

                field.appendChild(textarea);
            }

            card.appendChild(field);
        });

        const removeButton = createElement(
            'button',
            'text-xs text-[#E47777] hover:underline',
            'Remove risk'
        );

        removeButton.type = 'button';

        removeButton.addEventListener('click', () => {
            card.remove();
        });

        card.appendChild(removeButton);
        wrapper.appendChild(card);
    });

    const addButton = createElement(
        'button',
        'rounded-lg border border-[#414256] px-3 py-2 text-xs text-[#C5F36A]',
        '+ Add risk'
    );

    addButton.type = 'button';

    addButton.addEventListener('click', () => {
        const currentRisks = collectRiskEditor(wrapper);

        currentRisks.push({
            risk: '',
            level: 'medium',
            mitigation: '',
        });

        const newEditor = createRiskEditor(currentRisks);

        wrapper.replaceWith(newEditor);
    });

    wrapper.appendChild(addButton);

    return wrapper;
}

function collectRiskEditor(wrapper) {
    return [...wrapper.querySelectorAll('[data-risk-key]')]
        .reduce((risks, field, index) => {
            const riskIndex = Math.floor(index / 3);
            const key = field.dataset.riskKey;

            risks[riskIndex] ??= {};
            risks[riskIndex][key] = field.value.trim();

            return risks;
        }, []);
}

function createBriefField(label, path, value) {
    const wrapper = createElement('div', 'space-y-2');

    const fieldLabel = createElement(
        'label',
        'block text-xs font-medium uppercase tracking-wider text-[#929399]',
        label
    );

    if (path === 'risks') {
        const normalizedRisks = Array.isArray(value)
            ? value.map(item => {
                if (typeof item === 'string') {
                    try {
                        return JSON.parse(item);
                    } catch {
                        return {
                            risk: item,
                            level: 'medium',
                            mitigation: '',
                        };
                    }
                }

                return item;
            })
            : [];

        const editor = createRiskEditor(normalizedRisks);

        wrapper.appendChild(fieldLabel);
        wrapper.appendChild(editor);

        return wrapper;
    }

    const textarea = createElement(
        'textarea',
        'min-h-24 w-full rounded-lg border border-[#27282C] bg-[#0B0C0E] p-3 text-sm leading-6 text-[#F1F1F3] outline-none focus:border-[#C5F36A]'
    );

    textarea.value = formatFieldValue(value);
    textarea.dataset.path = path;

    fieldLabel.htmlFor = `brief-${path.replaceAll('.', '-')}`;
    textarea.id = fieldLabel.htmlFor;

    wrapper.appendChild(fieldLabel);
    wrapper.appendChild(textarea);

    return wrapper;
}

function renderBriefEditor(content) {
    briefEditor.replaceChildren();

    const fields = [
        ['Project overview', 'project_overview'],
        ['Objectives', 'objectives'],
        ['Functional requirements', 'functional_requirements'],
        ['Non-functional requirements', 'non_functional_requirements'],
        ['Deliverables', 'deliverables'],
        ['Assumptions', 'assumptions'],
        ['Dependencies', 'dependencies'],
        ['Risks', 'risks'],
        ['Open questions', 'open_questions'],
        ['Acceptance criteria', 'acceptance_criteria'],
        ['Implementation considerations', 'implementation_considerations'],
    ];

    fields.forEach(([label, path]) => {
        if (!(path in content)) return;

        briefEditor.appendChild(
            createBriefField(label, path, content[path])
        );
    });

    if (content.scope && typeof content.scope === 'object') {
        const scopeHeading = createElement(
            'h3',
            'border-b border-[#27282C] pb-3 text-sm font-semibold text-[#F1F1F3]',
            'Project scope'
        );

        briefEditor.appendChild(scopeHeading);

        [
            ['In scope', 'scope.in_scope'],
            ['Out of scope', 'scope.out_of_scope'],
            ['Requires confirmation', 'scope.requires_confirmation'],
        ].forEach(([label, path]) => {
            const value = content.scope[path.split('.')[1]];

            briefEditor.appendChild(
                createBriefField(label, path, value ?? [])
            );
        });
    }
}

function collectBriefContent() {
    const content = JSON.parse(JSON.stringify(currentBriefContent));

    briefEditor.querySelectorAll('textarea[data-path]').forEach(textarea => {
        const path = textarea.dataset.path;

        let originalValue = currentBriefContent;

        path.split('.').forEach(key => {
            originalValue = originalValue?.[key];
        });

        const parsedValue = parseFieldValue(
            textarea.value,
            originalValue,
            path
        );

        setNestedValue(content, path, parsedValue);
    });

    const riskEditor = briefEditor.querySelector('[data-risk-editor]');

    if (riskEditor) {
        content.risks = collectRiskEditor(riskEditor);
    }

    return content;
}

// --------------------------------------------------
// BRIEF CHANGE DETECTION
// --------------------------------------------------

function updateSaveButtonState() {
    if (!saveBriefButton) return;

    if (
        !currentBriefId ||
        !currentBriefContent ||
        savedBriefSnapshot === null
    ) {
        saveBriefButton.disabled = true;
        return;
    }

    try {
        const currentContent = collectBriefContent();

        const hasChanges =
            JSON.stringify(currentContent) !== savedBriefSnapshot;

        saveBriefButton.disabled = !hasChanges;

    } catch (error) {
        // Invalid or incomplete input is still an unsaved change.
        saveBriefButton.disabled = false;
    }
}

function initializeBriefSnapshot() {
    savedBriefSnapshot = JSON.stringify(currentBriefContent);
    updateSaveButtonState();
}

// Delegated listeners also detect changes in dynamically rendered risk fields.
briefEditor?.addEventListener('input', updateSaveButtonState);
briefEditor?.addEventListener('change', updateSaveButtonState);
briefEditor?.addEventListener('click', updateSaveButtonState);

// --------------------------------------------------
// BRIEF GENERATION
// --------------------------------------------------

async function generateBrief(event) {
    event?.preventDefault();

    console.info('[Spectacles] Generate brief clicked.');
    console.info('[Spectacles] Current analysis ID:', currentAnalysisId);

    if (!currentAnalysisId) {
        showBriefStatus(
            'No completed analysis ID found. Please run the analysis again.'
        );
        return;
    }

    if (generateBriefButton.disabled) return;

    generateBriefButton.disabled = true;

    const originalButtonText = generateBriefButton.textContent;

    generateBriefButton.textContent = 'Generating...';

    showBriefStatus('Generating structured project brief. Please wait...');

    try {
        const endpoint =
            `/api/v1/analyses/${currentAnalysisId}/brief`;

        console.info('[Spectacles] POST', endpoint);

        const payload = await request(endpoint, {
            method: 'POST',
        });

        console.info('[Spectacles] Brief API response:', payload);

        const brief = unwrap(payload);

        if (!brief?.id || !brief?.content) {
            throw new Error(
                'The API returned an invalid brief response. Check the response structure.'
            );
        }

        currentBriefId = brief.id;
        currentBriefContent = brief.content;
        currentBriefVersion = brief.version ?? 1;

        briefVersion.textContent =
            `VERSION ${currentBriefVersion}`;

        renderBriefEditor(currentBriefContent);

        // Mark generated content as the initial saved state.
        initializeBriefSnapshot();

        briefSection.classList.remove('hidden');
        validationSection?.classList.add('hidden');

        showBriefStatus(
            'Brief generated successfully. Review and edit the content.'
        );

        briefSection.scrollIntoView({
            behavior: 'smooth',
            block: 'start',
        });

    } catch (error) {
        console.error('[Spectacles] Brief generation failed:', error);

        showBriefStatus(
            `Brief generation failed: ${error.message}`
        );

    } finally {
        generateBriefButton.disabled = false;
        generateBriefButton.textContent = originalButtonText;
    }
}

generateBriefButton?.addEventListener('click', generateBrief);

// --------------------------------------------------
// SAVE BRIEF
// --------------------------------------------------

async function saveBrief() {
    if (!currentBriefId) {
        showBriefStatus('Generate a brief before saving.');
        return false;
    }

    let content;

    try {
        content = collectBriefContent();

    } catch (error) {
        showBriefStatus(error.message);
        return false;
    }

    // Do not send PATCH when the content has not changed.
    if (JSON.stringify(content) === savedBriefSnapshot) {
        updateSaveButtonState();
        showBriefStatus('No changes to save.');

        // Return true so validation can continue without an unnecessary save.
        return true;
    }

    saveBriefButton.disabled = true;

    showBriefStatus('Saving brief changes...');

    try {
        const payload = await request(
            `/api/v1/briefs/${currentBriefId}`,
            {
                method: 'PATCH',
                body: JSON.stringify({ content }),
            }
        );

        const brief = unwrap(payload);

        currentBriefContent = brief.content ?? content;
        currentBriefVersion = brief.version ?? currentBriefVersion;

        // Store the server-confirmed content as the new clean snapshot.
        savedBriefSnapshot = JSON.stringify(currentBriefContent);

        briefVersion.textContent = `VERSION ${currentBriefVersion}`;

        renderBriefEditor(currentBriefContent);

        updateSaveButtonState();

        showBriefStatus('Brief changes saved successfully.');

        return true;

    } catch (error) {
        console.error('[Spectacles] Brief save failed:', error);

        showBriefStatus(error.message);

        // Keep the button enabled if unsaved changes remain.
        updateSaveButtonState();

        return false;
    }
}

saveBriefButton?.addEventListener('click', event => {
    event.preventDefault();
    saveBrief();
});

// --------------------------------------------------
// VALIDATION RENDERING
// --------------------------------------------------

function renderValidationList(container, items, emptyMessage) {
    container.replaceChildren();

    if (!Array.isArray(items) || !items.length) {
        container.appendChild(
            createElement(
                'p',
                'text-sm text-[#929399]',
                emptyMessage
            )
        );

        return;
    }

    items.forEach(item => {
        const message = typeof item === 'string'
            ? item
            : item.message || item.description || JSON.stringify(item);

        const element = createElement(
            'div',
            'rounded-lg border border-[#27282C] bg-[#131416] p-3 text-sm text-[#F1F1F3]',
            message
        );

        container.appendChild(element);
    });
}

function renderValidation(validation) {
    validationSection.classList.remove('hidden');

    validationSummary.replaceChildren();

    const readiness = validation.readiness || {};
    const traceability = validation.traceability || {};
    const consistency = validation.consistency || {};
    const completeness = validation.completeness || {};

    const summaryItems = [
        ['Quality score', `${validation.score ?? 'N/A'}/100`],
        ['Readiness', readiness.status || 'Not available'],
        ['Readiness score', readiness.score ?? 'N/A'],
        ['Traceability', traceability.score ?? 'N/A'],
        [
            'Consistency',
            consistency.is_consistent === true ? 'Passed'
                : consistency.is_consistent === false ? 'Issues found'
                    : 'Not available',
        ],
        [
            'Completeness',
            completeness.is_complete === true ? 'Complete'
                : completeness.is_complete === false ? 'Incomplete'
                    : 'Not available',
        ],
    ];

    summaryItems.forEach(([label, value]) => {
        const card = createElement(
            'div',
            'rounded-lg border border-[#27282C] bg-[#131416] p-3'
        );

        card.appendChild(
            createElement(
                'p',
                'text-[10px] uppercase tracking-wider text-[#929399]',
                label
            )
        );

        card.appendChild(
            createElement(
                'p',
                'mt-2 text-sm font-medium text-[#F1F1F3]',
                String(value)
            )
        );

        validationSummary.appendChild(card);
    });

    renderValidationList(
        validationIssues,
        validation.issues || [],
        'No structural validation issues were found.'
    );

    renderValidationList(
        validationWarnings,
        validation.warnings || [],
        'No warnings were returned.'
    );

    const semanticReviewRequired =
        traceability.semantic_review_required === true ||
        Number(traceability.semantic_review_required) > 0 ||
        (validation.warnings || []).some(warning => {
            const code = typeof warning === 'string'
                ? warning
                : warning.code || warning.message || '';

            return String(code).includes(
                'SEMANTIC_TRACEABILITY_REVIEW_REQUIRED'
            );
        });

    if (semanticReviewRequired) {
        const warning = createElement(
            'div',
            'mt-4 rounded-lg border border-[#E9B85B] bg-[#19160F] p-4'
        );

        warning.appendChild(
            createElement(
                'p',
                'text-xs font-semibold uppercase tracking-wider text-[#E9B85B]',
                'Manual semantic review required'
            )
        );

        warning.appendChild(
            createElement(
                'p',
                'mt-2 text-sm leading-6 text-[#F1F1F3]',
                'Structural validation does not prove that every requirement and acceptance criterion is semantically correct. Review the requirement-to-brief mappings before treating this brief as ready.'
            )
        );

        validationWarnings.appendChild(warning);
    }

    validationSection.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}

// --------------------------------------------------
// VALIDATE BRIEF
// --------------------------------------------------

async function validateBrief() {
    if (!currentBriefId) {
        showBriefStatus('Generate a brief before validating.');
        return;
    }

    validateBriefButton.disabled = true;

    try {
        // Save first if necessary. If there are no changes,
        // saveBrief returns true without sending a PATCH request.
        const saved = await saveBrief();

        if (!saved) {
            return;
        }

        showBriefStatus('Validating brief quality and traceability...');

        const payload = await request(
            `/api/v1/briefs/${currentBriefId}/validate`,
            {
                method: 'POST',
            }
        );

        const validation = unwrap(payload);

        renderValidation(validation);

        showBriefStatus(
            validation.is_valid
                ? 'Validation completed. Review warnings and readiness.'
                : 'Validation completed with issues. Review the results.'
        );

    } catch (error) {
        console.error('[Spectacles] Brief validation failed:', error);

        showBriefStatus(error.message);

    } finally {
        validateBriefButton.disabled = false;
    }
}

validateBriefButton?.addEventListener('click', event => {
    event.preventDefault();
    validateBrief();
});

// --------------------------------------------------
// ANALYSIS SUBMISSION
// --------------------------------------------------

form.addEventListener('submit', async event => {
    event.preventDefault();

    const sourceRequest = input.value.trim();

    if (!sourceRequest || sourceRequest.length > MAX_LENGTH) {
        return;
    }

    submitButton.disabled = true;

    resultPanel.classList.add('hidden');
    briefGenerationSection?.classList.add('hidden');
    briefSection?.classList.add('hidden');
    validationSection?.classList.add('hidden');

    currentAnalysisId = null;
    currentBriefId = null;
    currentBriefContent = null;
    currentBriefVersion = null;
    savedBriefSnapshot = null;

    if (saveBriefButton) {
        saveBriefButton.disabled = true;
    }

    showStatus('Submitting project request...');

    try {
        const payload = await request('/api/v1/analyses', {
            method: 'POST',
            body: JSON.stringify({
                source_request: sourceRequest,
            }),
        });

        const created = unwrap(payload);
        const id = created.id || created.analysis?.id;

        if (!id) {
            throw new Error(
                'The API did not return an analysis ID.'
            );
        }

        // Preserve the ID immediately after successful submission.
        currentAnalysisId = id;

        showStatus('Request accepted. Starting analysis...');

        const analysis = await pollAnalysis(id);

        renderAnalysis(analysis);

    } catch (error) {
        console.error('[Spectacles] Analysis failed:', error);

        showStatus(error.message);

    } finally {
        submitButton.disabled = !input.value.trim();
    }
});
