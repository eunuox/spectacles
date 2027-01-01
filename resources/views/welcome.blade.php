
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Spectacles — See beyond the request.</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app" class="min-h-screen">
        <header class="topbar">
            <a href="/" class="brand">
                <span class="brand-mark">S.</span>
                <span>spectacles</span>
            </a>

            <div class="topbar-right">
                <span class="system-status">
                    <span class="status-dot"></span>
                    SYSTEM OPERATIONAL
                </span>
                <span class="topbar-version">OPERATIONAL WORKSPACE / 01</span>
            </div>
        </header>

        <main class="workspace">
            <section id="new-analysis" class="new-analysis">
                <div class="eyebrow">PROJECT INTELLIGENCE PLATFORM</div>

                <h1>
                    See beyond<br>
                    <span>the request.</span>
                </h1>

                <p class="intro">
                    Turn unstructured project requests into structured
                    requirements, actionable insights and development-ready briefs.
                </p>

                <div class="request-panel">
                    <div class="panel-heading">
                        <label for="source-request">PROJECT REQUEST</label>
                        <span>INPUT / 001</span>
                    </div>

                    <textarea
                        id="source-request"
                        placeholder="Describe the project, its objectives, expected features and any known constraints..."
                        maxlength="30000"
                    ></textarea>

                    <div class="request-footer">
                        <span id="character-count">0 / 30,000 characters</span>

                        <button id="analyse-button" type="button">
                            <span>Analyse request</span>
                            <span aria-hidden="true">↗</span>
                        </button>
                    </div>
                </div>

                <div id="analysis-error" class="error-message" hidden></div>

                <div class="capabilities">
                    <div>
                        <span class="capability-index">01</span>
                        <span>Requirement extraction</span>
                    </div>
                    <div>
                        <span class="capability-index">02</span>
                        <span>Risk identification</span>
                    </div>
                    <div>
                        <span class="capability-index">03</span>
                        <span>Clarification mapping</span>
                    </div>
                    <div>
                        <span class="capability-index">04</span>
                        <span>Brief generation</span>
                    </div>
                </div>
            </section>

            <section id="analysis-workspace" hidden>
                <div class="workspace-heading">
                    <div>
                        <div class="eyebrow">ANALYSIS WORKSPACE</div>
                        <h2 id="analysis-title">Project analysis</h2>
                        <p id="analysis-summary"></p>
                    </div>

                    <button id="new-request-button" class="secondary-button">
                        + New analysis
                    </button>
                </div>

                <div id="analysis-metrics" class="metrics-grid"></div>

                <nav class="workspace-tabs" aria-label="Analysis sections">
                    <button class="tab active" data-tab="requirements">Requirements</button>
                    <button class="tab" data-tab="risks">Risk assessment</button>
                    <button class="tab" data-tab="questions">Clarifications</button>
                    <button class="tab" data-tab="brief">Project brief</button>
                </nav>

                <div id="tab-content"></div>
            </section>
        </main>

        <footer class="footer">
            <span>SPECTACLES / SEE BEYOND THE REQUEST.</span>
            <span>REQUIREMENT INTELLIGENCE SYSTEM</span>
        </footer>
    </div>
</body>
</html>
