
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0B0C0E">

    <title>Spectacles — See beyond the request</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <div class="flex min-h-screen">

        <!-- Sidebar -->
        <aside class="sidebar fixed inset-y-0 left-0 z-30 flex flex-col items-center py-4">
            <div class="mb-5 text-[#C5F36A]">
                <svg width="23" height="23" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7">
                    <path d="M4 7h16M4 12h10M4 17h16"/>
                </svg>
            </div>

            <nav class="flex flex-col items-center gap-3">
                <a href="/" class="nav-item active" title="Home">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                    </svg>
                </a>

                <a href="#analysisResult" class="nav-item" title="Analysis">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8">
                        <path d="M4 6h16M4 12h16M4 18h16"/>
                        <circle cx="9" cy="6" r="2" fill="#1D1F30"/>
                        <circle cx="15" cy="12" r="2" fill="#1D1F30"/>
                    </svg>
                </a>

                <a href="#briefSection" class="nav-item" title="Project brief">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8">
                        <path d="M7 3h7l5 5v13H7z"/>
                        <path d="M14 3v6h5M10 13h6M10 17h6"/>
                    </svg>
                </a>

                <div class="my-1 h-px w-7 bg-[#414256]"></div>

                <a href="#workflow" class="nav-item" title="Workflow">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M3 12h18M12 3a15 15 0 0 1 0 18"/>
                    </svg>
                </a>
            </nav>
        </aside>

        <!-- Main -->
        <main class="ml-[52px] flex min-h-screen flex-1 flex-col">

            <!-- Application Header -->
            <header class="app-header">
                <a href="/" class="header-brand">
                    <div class="brand-mark">S.</div>
                    <span class="brand-name">spectacles</span>
                </a>

                <div class="header-meta">
                    <div class="system-status">
                        <span class="status-dot"></span>
                        <span>SYSTEM OPERATIONAL</span>
                    </div>

                    <span class="workspace-label">
                        OPERATIONAL WORKSPACE / 01
                    </span>
                </div>
            </header>

            <!-- Landing Content -->
            <section class="mx-auto flex w-full max-w-[900px] flex-1 flex-col justify-center px-6 py-16 sm:px-12">

                <div class="mx-auto w-full max-w-[695px]">

                    <!-- Hero -->
                    <div class="eyebrow mb-7">
                        Project intelligence platform
                    </div>

                    <h1 class="text-[clamp(3.4rem,7vw,5rem)] font-semibold leading-[.98] tracking-[-.075em]">
                        See beyond
                        <span class="block text-[#C5F36A]">the request.</span>
                    </h1>

                    <p class="mt-6 max-w-[500px] text-sm leading-7 text-[#929399]">
                        Turn unstructured project requests into structured
                        requirements, actionable insights and development-ready briefs.
                    </p>

                    <!-- Request Form -->
                    <form id="analysisForm" class="request-panel mt-9 overflow-hidden">

                        <div class="flex items-center justify-between border-b border-[#27282C] px-5 py-4">
                            <label for="projectRequest"
                                   class="text-[9px] font-medium tracking-[.2em] text-[#929399]">
                                PROJECT REQUEST
                            </label>

                            <span class="text-[9px] tracking-[.15em] text-[#686A72]">
                                INPUT / 001
                            </span>
                        </div>

                        <div class="px-5 pt-5">
                            <textarea
                                id="projectRequest"
                                name="source_request"
                                maxlength="30000"
                                required
                                class="request-input"
                                placeholder="Describe the project, its objectives, expected features and any known constraints..."
                            ></textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-[#27282C] px-5 py-3.5">

                            <span class="text-[10px] text-[#777982]">
                                <span id="characterCount">0</span> / 30,000 characters
                            </span>

                            <button
                                id="analyseButton"
                                type="submit"
                                disabled
                                class="primary-button"
                            >
                                Analyse request

                                <svg width="15" height="15" viewBox="0 0 24 24"
                                     fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M7 17 17 7M7 7h10v10"/>
                                </svg>
                            </button>
                        </div>
                    </form>

                    <p id="statusMessage"
                       class="status-message mt-3"
                       role="status"
                       aria-live="polite"></p>

                    <!-- Workflow -->
                    <div id="workflow" class="mt-5 grid grid-cols-2 gap-5 sm:grid-cols-4">

                        <div>
                            <span class="step-number">01</span>
                            <p class="mt-2 text-[11px] text-[#929399]">
                                Requirement extraction
                            </p>
                        </div>

                        <div>
                            <span class="step-number">02</span>
                            <p class="mt-2 text-[11px] text-[#929399]">
                                Risk identification
                            </p>
                        </div>

                        <div>
                            <span class="step-number">03</span>
                            <p class="mt-2 text-[11px] text-[#929399]">
                                Clarification mapping
                            </p>
                        </div>

                        <div>
                            <span class="step-number">04</span>
                            <p class="mt-2 text-[11px] text-[#929399]">
                                Brief generation
                            </p>
                        </div>

                    </div>

                    <!-- Analysis Results -->
                    <section id="analysisResult" class="hidden mt-16">

                        <!-- Requirement Analysis -->
                        <div class="mb-6 flex items-center justify-between">
                            <div>
                                <span class="eyebrow">Analysis output</span>
                                <h2 class="mt-2 text-2xl font-semibold tracking-tight">
                                    Requirement analysis
                                </h2>
                            </div>

                            <span class="text-xs text-[#929399]">
                                <span id="requirementCount">0</span> requirements
                            </span>
                        </div>

                        <p id="resultSummary"
                           class="mb-7 text-sm leading-7 text-[#929399]"></p>

                        <div class="grid gap-5 sm:grid-cols-3">

                            <!-- Confirmed -->
                            <div>
                                <h3 class="mb-3 text-xs font-semibold text-[#C5F36A]">
                                    Confirmed
                                </h3>
                                <div id="confirmedList" class="space-y-2"></div>
                            </div>

                            <!-- Unclear -->
                            <div>
                                <h3 class="mb-3 text-xs font-semibold text-[#E9B85B]">
                                    Unclear
                                </h3>
                                <div id="unclearList" class="space-y-2"></div>
                            </div>

                            <!-- Missing -->
                            <div>
                                <h3 class="mb-3 text-xs font-semibold text-[#E47777]">
                                    Missing
                                </h3>
                                <div id="missingList" class="space-y-2"></div>
                            </div>

                        </div>

                        <!-- Risk Assessment -->
                        <section id="riskAssessment" class="mt-14">

                            <div class="mb-6 flex items-center justify-between">
                                <div>
                                    <span class="eyebrow">Risk intelligence</span>
                                    <h2 class="mt-2 text-2xl font-semibold tracking-tight">
                                        Risk assessment
                                    </h2>
                                </div>

                                <span id="riskCount" class="text-xs text-[#929399]">
                                    0 risks
                                </span>
                            </div>

                            <div id="riskList" class="grid gap-4 sm:grid-cols-2"></div>

                        </section>

                        <!-- Clarification Questions -->
                        <section id="clarificationSection" class="mt-14">

                            <div class="mb-6 flex items-center justify-between">
                                <div>
                                    <span class="eyebrow">Requirement clarification</span>
                                    <h2 class="mt-2 text-2xl font-semibold tracking-tight">
                                        Questions to resolve
                                    </h2>
                                </div>

                                <span id="questionCount" class="text-xs text-[#929399]">
                                    0 questions
                                </span>
                            </div>

                            <div id="questionList" class="space-y-3"></div>

                        </section>

                        <!-- Generate Brief -->
                        <section id="briefGenerationSection" class="mt-14 hidden">

                            <div class="rounded-xl border border-[#27282C] bg-[#131416] p-6">

                                <span class="eyebrow">
                                    Next workflow stage
                                </span>

                                <h2 class="mt-3 text-xl font-semibold tracking-tight">
                                    Generate project brief
                                </h2>

                                <p class="mt-3 text-sm leading-7 text-[#929399]">
                                    Convert the analysed requirements, identified risks
                                    and unresolved questions into an editable project
                                    specification.
                                </p>

                                <button
                                    id="generateBriefButton"
                                    type="button"
                                    class="primary-button mt-6"
                                >
                                    Generate project brief

                                    <svg width="15" height="15" viewBox="0 0 24 24"
                                         fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M7 17 17 7M7 7h10v10"/>
                                    </svg>
                                </button>

                            </div>

                        </section>

                        <!-- Project Brief -->
                        <section id="briefSection" class="mt-16 hidden">

                            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">

                                <div>
                                    <span class="eyebrow">
                                        Project documentation
                                    </span>

                                    <h2 class="mt-2 text-2xl font-semibold tracking-tight">
                                        Project brief
                                    </h2>

                                    <p class="mt-2 text-sm leading-7 text-[#929399]">
                                        Review and edit the generated project specification.
                                    </p>
                                </div>

                                <span id="briefVersion"
                                      class="text-xs tracking-wider text-[#929399]">
                                    VERSION 01
                                </span>

                            </div>

                            <!-- Brief Actions -->
                            <div class="mb-6 flex flex-wrap gap-3">

                                <button
                                    id="saveBriefButton"
                                    type="button"
                                    class="primary-button"
                                >
                                    Save changes
                                </button>

                                <button
                                    id="validateBriefButton"
                                    type="button"
                                    class="rounded-lg border border-[#27282C] px-5 py-3 text-sm font-semibold text-[#F1F1F3] transition hover:bg-[#191A1D]"
                                >
                                    Validate brief
                                </button>

                            </div>

                            <!-- Dynamic Brief Editor -->
                            <div id="briefEditor" class="space-y-5"></div>

                            <p
                                id="briefStatus"
                                class="mt-4 text-sm text-[#929399]"
                                role="status"
                                aria-live="polite"
                            ></p>

                            <!-- Validation Report -->
                            <section id="validationSection" class="mt-12 hidden">

                                <div class="mb-6">
                                    <span class="eyebrow">
                                        Quality control
                                    </span>

                                    <h2 class="mt-2 text-2xl font-semibold tracking-tight">
                                        Validation report
                                    </h2>

                                    <p class="mt-2 text-sm leading-7 text-[#929399]">
                                        Structural quality, requirement coverage,
                                        consistency and project readiness.
                                    </p>
                                </div>

                                <!-- Summary -->
                                <div
                                    id="validationSummary"
                                    class="mb-6 rounded-xl border border-[#27282C] bg-[#131416] p-5"
                                ></div>

                                <!-- Issues -->
                                <div
                                    id="validationIssues"
                                    class="space-y-3"
                                ></div>

                                <!-- Warnings -->
                                <div
                                    id="validationWarnings"
                                    class="mt-6 space-y-3"
                                ></div>

                            </section>

                        </section>

                    </section>

                </div>
            </section>

            <!-- Footer -->
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-[#27282C] px-8 py-5 sm:px-16">

                <span class="text-[9px] tracking-[.15em] text-[#686A72]">
                    SPECTACLES / SEE BEYOND THE REQUEST.
                </span>

                <span class="text-[9px] tracking-[.15em] text-[#686A72]">
                    REQUIREMENT INTELLIGENCE SYSTEM
                </span>

            </footer>

        </main>
    </div>
</body>
</html>
