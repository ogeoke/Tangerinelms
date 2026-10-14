<div class="audit-drawer-layer" data-log-drawer hidden>
    <div class="audit-drawer-overlay" data-drawer-close aria-hidden="true"></div>
    <aside class="audit-drawer" role="dialog" aria-modal="true" aria-labelledby="audit-drawer-title" tabindex="-1">
        <header class="audit-drawer__header">
            <h2 id="audit-drawer-title">Log Details</h2>
            <button type="button" class="audit-drawer__close" data-drawer-close aria-label="Close log details"><i
                        data-lucide="x" aria-hidden="true"></i></button>
        </header>
        <div class="audit-drawer__body" data-drawer-body aria-live="polite">
            <div class="audit-drawer__loading" data-drawer-loading>
                <span></span><span></span><span></span><span></span>
                <p>Loading log details…</p>
            </div>
            <div class="audit-drawer__error" data-drawer-error hidden>
                <i data-lucide="circle-alert" aria-hidden="true"></i>
                <h3>Unable to load log details.</h3>
                <button type="button" class="audit-btn" data-drawer-retry>Try Again</button>
            </div>
            <div data-drawer-content hidden>
                <p class="audit-drawer__breadcrumb">Audit Logger <span>›</span> <b data-detail-type-breadcrumb></b>
                    <span>›</span> Event #<b data-detail-id></b></p>
                <section class="audit-detail__hero">
                    <span class="audit-detail__mark" aria-hidden="true"></span>
                    <div><h3 data-detail-action></h3>
                        <p data-detail-event-type></p>
                        <time><i data-lucide="calendar" aria-hidden="true"></i> <span data-detail-date></span></time>
                    </div>
                    <span class="audit-status" data-detail-status><i></i><span></span></span>
                </section>
                <section class="audit-detail__cards">
                    <article><i data-lucide="user-round" aria-hidden="true"></i>
                        <div><small>User</small><strong data-detail-user></strong></div>
                    </article>
                    <article class="audit-detail__card--source"><i data-lucide="network" aria-hidden="true"></i>
                        <div><small>Source</small><strong data-detail-ip></strong><span>IP Address</span></div>
                        <button type="button" class="audit-copy" data-copy-field="ip" aria-label="Copy IP address"><i
                                    data-lucide="copy"></i></button>
                    </article>
                    <article><i data-lucide="monitor" aria-hidden="true"></i>
                        <div><small>Client</small><strong data-detail-browser></strong><span data-detail-os></span>
                        </div>
                    </article>
                </section>
                <section class="audit-detail__section" data-detail-resource-section hidden>
                    <h3>Affected <span data-detail-resource-type>Resource</span></h3>
                    <dl data-detail-resource></dl>
                    <div class="audit-related" data-detail-related-wrap hidden>
                        <h4 data-detail-related-label></h4>
                        <ul data-detail-related></ul>
                    </div>
                </section>
                <section class="audit-detail__section" data-detail-changes-section hidden><h3>Changes</h3>
                    <div class="audit-changes" data-detail-changes></div>
                </section>
                <section class="audit-detail__section" data-detail-context-section hidden><h3>Additional Details</h3>
                    <dl data-detail-context></dl>
                </section>
                <section class="audit-detail__section" data-detail-outcomes-section hidden><h3>Results by User</h3>
                    <div data-detail-outcomes></div>
                </section>
                <section class="audit-detail__section"><h3>Event Details</h3>
                    <dl>
                        <div>
                            <dt>Action</dt>
                            <dd data-detail-action-row></dd>
                        </div>
                        <div>
                            <dt>Log Type</dt>
                            <dd data-detail-type></dd>
                        </div>
                        <div data-detail-result-row hidden>
                            <dt>Result</dt>
                            <dd data-detail-result></dd>
                        </div>
                        <div>
                            <dt>Date &amp; Time</dt>
                            <dd data-detail-date-row></dd>
                        </div>
                        <div>
                            <dt>URL</dt>
                            <dd class="audit-detail__value-copy"><span data-detail-url></span>
                                <button type="button" class="audit-copy" data-copy-field="url" aria-label="Copy URL"><i
                                            data-lucide="copy"></i> Copy
                                </button>
                            </dd>
                        </div>
                        <div>
                            <dt>Originating File</dt>
                            <dd class="audit-detail__value-copy"><span data-detail-file></span>
                                <button type="button" class="audit-copy" data-copy-field="originatingfile"><i
                                            data-lucide="copy"></i> Copy
                                </button>
                            </dd>
                        </div>
                    </dl>
                </section>
                <section class="audit-detail__section"><h3>Description</h3>
                    <div class="audit-description" data-detail-description></div>
                </section>
                <details class="audit-technical">
                    <summary><span><i data-lucide="chevron-down"></i> Technical Information</span>
                        <button type="button" class="audit-copy" data-copy-field="debuginfo"><i data-lucide="copy"></i>
                            Copy
                        </button>
                    </summary>
                    <pre data-detail-debug></pre>
                </details>
                <div class="audit-detail__downloads"><a class="audit-btn audit-btn--primary" data-detail-pdf><i
                                data-lucide="download"></i> Download Log as PDF</a><a class="audit-btn"
                                                                                      data-detail-text><i
                                data-lucide="download"></i> Download Log as Text</a></div>
                <div class="audit-copy-notice" data-copy-notice role="status" aria-live="polite" hidden></div>
            </div>
        </div>
    </aside>
</div>
