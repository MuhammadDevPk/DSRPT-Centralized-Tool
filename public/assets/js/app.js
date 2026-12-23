'use strict';

(() => {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';
    const liveStatus = document.getElementById('live-status');
    let toastTimer = null;

    const TOUR_STEPS = [
        { panel: 'panel-overview', label: 'Step 1 of 5 · Overview & 8 monitored tools — try a timeout or jump ahead.', nextLabel: 'Next: AI Switchboard →' },
        { panel: 'panel-ai', label: 'Step 2 of 5 · Stateless EU AI switchboard — test 404 failover & 1-dropdown swap.', nextLabel: 'Next: EU Sentry →' },
        { panel: 'panel-sentry', label: 'Step 3 of 5 · EU Sentry Frankfurt — see raw PII blocked before storage.', nextLabel: 'Next: Alerts & Digest →' },
        { panel: 'panel-alerts', label: 'Step 4 of 5 · Maintainer-first routing — Sara stays at 0 interruptions.', nextLabel: 'Next: Roadmap & DSGVO →' },
        { panel: 'panel-roadmap', label: 'Step 5 of 5 · Weeks 1–2 plan & German DSGVO / EU AI Act readiness.', nextLabel: 'Restart: Overview ↺' },
    ];
    let currentTourIndex = 0;

    function announce(message) {
        if (liveStatus) {
            liveStatus.textContent = '';
            window.setTimeout(() => {
                liveStatus.textContent = message;
            }, 20);
        }
    }

    function showToast(message) {
        let toast = document.getElementById('api-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'api-toast';
            toast.className = 'api-toast';
            document.body.appendChild(toast);
        }
        toast.textContent = message;
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(() => {
            if (toast && toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 4500);
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    async function postSimulation(url, payload, triggerBtn) {
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.setAttribute('aria-busy', 'true');
        }
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const data = await response.json().catch(() => null);
            if (!response.ok) {
                const msg = data && data.error && data.error.message
                    ? String(data.error.message)
                    : 'Simulation request failed (HTTP ' + String(response.status) + ').';
                showToast(msg);
                announce(msg);
                return null;
            }
            return data;
        } catch (_err) {
            const msg = 'Network error communicating with control room backend.';
            showToast(msg);
            announce(msg);
            return null;
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.removeAttribute('aria-busy');
            }
        }
    }

    function renderKpis(kpis) {
        if (!kpis) {
            return;
        }
        const allHealthy = kpis.healthy_services === kpis.total_services;
        const ratio = document.getElementById('kpi-services-ratio');
        const servicesCard = document.getElementById('kpi-card-services');
        if (ratio) {
            ratio.textContent = String(kpis.healthy_services) + ' / ' + String(kpis.total_services);
        }
        if (servicesCard) {
            servicesCard.className = 'kpi-card ' + (allHealthy ? 'kpi-healthy' : 'kpi-alert');
        }
        const sara = document.getElementById('kpi-sara-interruptions');
        if (sara) {
            sara.textContent = String(kpis.sara_interruptions);
        }
        const alertsSub = document.getElementById('kpi-maintainer-alerts');
        if (alertsSub) {
            const maintainer = alertsSub.dataset.maintainer || 'Malik';
            alertsSub.textContent = 'Maintainer (' + maintainer + ') handled ' + String(kpis.maintainer_alerts_24h) + ' alert(s) in 24h';
        }
        const activeModel = document.getElementById('kpi-active-model');
        if (activeModel) {
            activeModel.textContent = String(kpis.active_ai_model);
        }
        const topHealthPill = document.getElementById('topbar-health-pill');
        const topHealthText = document.getElementById('topbar-health-text');
        if (topHealthPill) {
            topHealthPill.className = 'live-status-pill ' + (allHealthy ? 'live-pill-ok' : 'live-pill-alert');
        }
        if (topHealthText) {
            topHealthText.textContent = String(kpis.healthy_services) + '/' + String(kpis.total_services) + ' tools healthy · EU-only';
        }
        const topSaraMeta = document.getElementById('topbar-sara-meta');
        if (topSaraMeta) {
            topSaraMeta.textContent = String(kpis.sara_interruptions) + ' interruptions';
        }
        renderAuditMetrics(kpis.db_audit);
    }

    function renderAuditMetrics(audit) {
        if (!audit) {
            return;
        }
        const matchesEl = document.getElementById('kpi-canary-matches');
        const auditCard = document.getElementById('kpi-card-audit');
        if (matchesEl) {
            matchesEl.textContent = String(audit.canary_matches) + ' leaks';
        }
        if (auditCard) {
            auditCard.className = 'kpi-card ' + (audit.clean ? 'kpi-healthy' : 'kpi-alert');
        }
        const badge = document.getElementById('sentry-audit-badge');
        if (badge) {
            badge.textContent = 'LIVE CANARY PROOF: ' + String(audit.canary_matches) + ' MATCHES';
            badge.className = 'badge ' + (audit.clean ? 'badge-healthy' : 'badge-critical');
        }
        const details = document.getElementById('sentry-audit-details');
        if (details) {
            details.textContent = 'Scanned ' + String(audit.tables_scanned)
                + ' operational SQLite tables and ' + String(audit.log_bytes_scanned)
                + ' log bytes for 12 synthetic PII/manuscript canaries.';
        }
    }

    function renderServices(services) {
        if (!Array.isArray(services)) {
            return;
        }
        services.forEach((svc) => {
            const slugEscaped = CSS.escape(String(svc.slug));
            const card = document.querySelector('[data-service-slug="' + slugEscaped + '"]');
            if (card) {
                card.className = 'service-card status-' + String(svc.status);
                const badge = card.querySelector('[data-field="status-badge"]');
                if (badge) {
                    badge.className = 'badge badge-' + String(svc.status);
                    badge.textContent = String(svc.status_label);
                }
                const msg = card.querySelector('[data-field="summary-note"]');
                if (msg) {
                    msg.textContent = String(svc.summary_note);
                }
                const httpEl = card.querySelector('[data-field="http-cadence"]');
                if (httpEl) {
                    const code = Number(svc.http_status) > 0 ? 'HTTP ' + String(svc.http_status) : 'TIMEOUT';
                    httpEl.textContent = code + ' · ' + String(svc.heartbeat_interval_min) + 'm';
                }
                const syncedEl = card.querySelector('[data-field="sync-count"]');
                if (syncedEl && Number(svc.sync_expected_count) > 0) {
                    syncedEl.textContent = String(svc.sync_processed_count) + ' / ' + String(svc.sync_expected_count)
                        + ' (' + String(svc.sync_duration_sec) + 's)';
                }
            }
            const channelRow = document.querySelector('[data-channel-slug="' + slugEscaped + '"]');
            if (channelRow) {
                const stateSpan = channelRow.querySelector('[data-field="channel-state"]');
                if (stateSpan) {
                    stateSpan.className = 'channel-state channel-' + String(svc.status);
                    const stateText = Number(svc.sync_expected_count) > 0
                        ? String(svc.sync_processed_count) + '/' + String(svc.sync_expected_count) + ' synced'
                        : (Number(svc.http_status) > 0 ? 'HTTP ' + String(svc.http_status) : 'Timeout');
                    const dot = el('span', 'channel-dot');
                    dot.setAttribute('aria-hidden', 'true');
                    stateSpan.replaceChildren(dot, document.createTextNode(' ' + stateText));
                }
            }
        });
    }

    function renderAiGateway(ai) {
        if (!ai || !ai.state) {
            return;
        }
        const st = ai.state;
        const setText = (id, val) => {
            const node = document.getElementById(id);
            if (node) {
                node.textContent = String(val);
            }
        };
        setText('ai-active-model', st.active_model);
        setText('ai-backup-model', st.backup_model);
        setText('ai-failover-status', st.failover_active ? 'Auto-Failover Active' : 'Normal Primary Routing');
        setText('ai-retired-model', st.retired_model || 'None');
        setText('ai-budget-readout', '€' + String(st.daily_spent_eur) + ' / €' + String(st.daily_budget_eur));

        const select = document.getElementById('ai-model-select');
        if (select) {
            select.value = String(st.active_model);
        }
        const progress = document.getElementById('ai-budget-progress');
        if (progress) {
            progress.value = Number(st.budget_percent_used) || 0;
        }
        const quotasList = document.getElementById('ai-tool-quotas');
        if (quotasList && Array.isArray(ai.tool_quotas)) {
            const items = ai.tool_quotas.map((tool) => {
                const li = el('li');
                li.appendChild(el('span', '', tool.label));
                li.appendChild(el('code', 'mono', String(tool.requests_24h) + ' / ' + String(tool.daily_quota) + ' req/24h'));
                return li;
            });
            quotasList.replaceChildren(...items);
        }
        const tbody = document.getElementById('ai-logs-tbody');
        if (tbody && Array.isArray(ai.logs)) {
            const rows = ai.logs.map((log) => {
                const tr = el('tr');
                const tdTool = el('td');
                tdTool.appendChild(el('code', '', log.tool_id));
                const tdModel = el('td');
                tdModel.appendChild(el('code', '', log.model_id));
                const tdStatus = el('td');
                tdStatus.appendChild(el('span', 'badge badge-log-' + String(log.status), log.status_label));
                tr.append(
                    tdTool,
                    tdModel,
                    tdStatus,
                    el('td', '', log.http_status),
                    el('td', '', String(log.latency_ms) + ' ms'),
                    el('td', '', log.tokens),
                );
                return tr;
            });
            tbody.replaceChildren(...rows);
        }
    }

    function renderSentryEvents(events) {
        const tbody = document.getElementById('sentry-events-tbody');
        if (!tbody || !Array.isArray(events)) {
            return;
        }
        const rows = events.map((evt) => {
            const tr = el('tr');
            const tdId = el('td', 'cell-nowrap');
            tdId.appendChild(el('code', '', evt.event_id));
            const tdSvc = el('td', 'cell-nowrap');
            tdSvc.appendChild(el('code', '', evt.service_slug));
            const tdCls = el('td', 'cell-nowrap');
            tdCls.appendChild(el('code', '', evt.exception_class));
            const tdCount = el('td', 'cell-nowrap');
            tdCount.appendChild(el('strong', '', evt.redactions_applied));
            tr.append(tdId, tdSvc, tdCls, el('td', '', evt.sanitized_message), tdCount);
            return tr;
        });
        tbody.replaceChildren(...rows);
    }

    function renderMaintainerAndDigest(dashboard) {
        const alertsTbody = document.getElementById('alerts-tbody');
        if (alertsTbody && Array.isArray(dashboard.alerts)) {
            const rows = dashboard.alerts.map((alert) => {
                const tr = el('tr');
                const tdRole = el('td', 'cell-nowrap');
                tdRole.appendChild(el('strong', '', alert.routed_to));
                const tdChan = el('td', 'cell-nowrap');
                tdChan.appendChild(el('code', '', alert.channel_label || alert.channel));
                const tdSvc = el('td', 'cell-nowrap');
                tdSvc.appendChild(el('code', '', alert.service_slug));
                const tdSara = el('td', 'cell-nowrap');
                tdSara.appendChild(el('span', 'badge badge-healthy', 'No (0)'));
                tr.append(tdRole, tdChan, tdSvc, el('td', '', alert.summary), tdSara);
                return tr;
            });
            alertsTbody.replaceChildren(...rows);
        }
        const incList = document.getElementById('incident-timeline-list');
        if (incList && Array.isArray(dashboard.incidents)) {
            const items = dashboard.incidents.map((inc) => {
                const li = el('li', 'incident-item');
                li.append(
                    el('span', 'badge badge-inc-' + String(inc.status), String(inc.status).toUpperCase()),
                    el('strong', '', inc.title),
                    el('span', 'muted', inc.staff_impact),
                );
                return li;
            });
            incList.replaceChildren(...items);
        }
        const digest = dashboard.weekly_digest;
        if (digest) {
            const costEl = document.getElementById('digest-projected-cost');
            if (costEl) {
                costEl.textContent = '€' + String(digest.projected_monthly_eur);
            }
            const badge = document.getElementById('digest-interruptions-badge');
            if (badge) {
                badge.textContent = 'Sara Interruptions: ' + String(digest.sara_interruptions);
            }
            const hlList = document.getElementById('digest-highlights-list');
            if (hlList && Array.isArray(digest.highlights)) {
                hlList.replaceChildren(...digest.highlights.map((line) => el('li', '', line)));
            }
        }
    }

    function applyDashboard(dashboard) {
        if (!dashboard) {
            return;
        }
        renderKpis(dashboard.kpis);
        renderServices(dashboard.services);
        renderAiGateway(dashboard.ai_gateway);
        renderSentryEvents(dashboard.sentry_events);
        renderMaintainerAndDigest(dashboard);
    }

    function syncSidebarAndTour(panelId) {
        document.querySelectorAll('.sidebar-link[data-tab-jump]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-tab-jump') === panelId);
        });
        const idx = TOUR_STEPS.findIndex((s) => s.panel === panelId);
        if (idx >= 0) {
            currentTourIndex = idx;
            const stepText = document.getElementById('tour-step-text');
            const nextBtn = document.getElementById('btn-tour-next');
            const prevBtn = document.getElementById('btn-tour-prev');
            if (stepText) {
                stepText.textContent = TOUR_STEPS[idx].label;
            }
            if (nextBtn) {
                nextBtn.textContent = TOUR_STEPS[idx].nextLabel;
            }
            if (prevBtn) {
                prevBtn.disabled = idx === 0;
            }
        }
    }

    function wireTabs() {
        const container = document.querySelector('[data-tabs]');
        if (!container) {
            return;
        }
        const tabs = Array.from(container.querySelectorAll('[role="tab"]'));
        const panels = Array.from(container.querySelectorAll('[role="tabpanel"]'));

        function selectTab(nextTab, moveFocus) {
            const panelId = nextTab.getAttribute('data-panel');
            tabs.forEach((tab) => {
                const selected = tab === nextTab;
                tab.setAttribute('aria-selected', selected ? 'true' : 'false');
                tab.tabIndex = selected ? 0 : -1;
            });
            panels.forEach((panel) => {
                if (panel.id === panelId) {
                    panel.hidden = false;
                    panel.tabIndex = 0;
                } else {
                    panel.hidden = 'until-found';
                    panel.removeAttribute('tabindex');
                }
            });
            if (panelId) {
                syncSidebarAndTour(panelId);
            }
            nextTab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            if (moveFocus) {
                nextTab.focus();
            }
        }

        function jumpToPanel(panelId, scrollFrame) {
            const owner = tabs.find((tab) => tab.getAttribute('data-panel') === panelId);
            if (!owner) {
                return;
            }
            selectTab(owner, false);
            if (scrollFrame) {
                const main = document.getElementById('main-content');
                if (main) {
                    main.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        }

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => selectTab(tab, false));
            tab.addEventListener('keydown', (event) => {
                let targetIndex = null;
                if (event.key === 'ArrowRight') {
                    targetIndex = (index + 1) % tabs.length;
                } else if (event.key === 'ArrowLeft') {
                    targetIndex = (index - 1 + tabs.length) % tabs.length;
                } else if (event.key === 'Home') {
                    targetIndex = 0;
                } else if (event.key === 'End') {
                    targetIndex = tabs.length - 1;
                }
                if (targetIndex !== null) {
                    event.preventDefault();
                    selectTab(tabs[targetIndex], true);
                }
            });
        });

        panels.forEach((panel) => {
            panel.addEventListener('beforematch', () => {
                const owner = tabs.find((tab) => tab.getAttribute('data-panel') === panel.id);
                if (owner) {
                    selectTab(owner, false);
                }
            });
        });

        document.addEventListener('click', (event) => {
            const jumpBtn = event.target instanceof Element ? event.target.closest('[data-tab-jump]') : null;
            if (jumpBtn instanceof HTMLElement) {
                const targetPanel = jumpBtn.getAttribute('data-tab-jump');
                if (targetPanel) {
                    const shouldScroll = jumpBtn.closest('.hero-header') !== null;
                    jumpToPanel(targetPanel, shouldScroll);
                }
                return;
            }
            const actionBtn = event.target instanceof Element ? event.target.closest('[data-action]') : null;
            if (!(actionBtn instanceof HTMLButtonElement)) {
                return;
            }
            if (actionBtn.dataset.action === 'tour-next') {
                const nextIdx = (currentTourIndex + 1) % TOUR_STEPS.length;
                jumpToPanel(TOUR_STEPS[nextIdx].panel, false);
            } else if (actionBtn.dataset.action === 'tour-prev') {
                const prevIdx = Math.max(0, currentTourIndex - 1);
                jumpToPanel(TOUR_STEPS[prevIdx].panel, false);
            }
        });

        syncSidebarAndTour('panel-overview');
    }

    function wireActions() {
        document.addEventListener('click', async (event) => {
            const btn = event.target instanceof Element ? event.target.closest('[data-action]') : null;
            if (!(btn instanceof HTMLButtonElement)) {
                return;
            }
            const action = btn.dataset.action;

            if (action === 'heartbeat-fail') {
                const scenario = btn.dataset.scenario || 'timeout_partial';
                const res = await postSimulation('/api/simulations/heartbeat/fail', { scenario }, btn);
                if (res && res.dashboard) {
                    applyDashboard(res.dashboard);
                    const msg = 'Simulated ' + scenario + ' on Master Papers Sheet. Alert routed to Maintainer (Sara: 0 interruptions).';
                    showToast(msg);
                    announce(msg);
                }
            } else if (action === 'heartbeat-recover') {
                const slug = btn.dataset.slug || 'master-papers-sheet';
                const res = await postSimulation('/api/simulations/heartbeat/recover', { service_slug: slug }, btn);
                if (res && res.dashboard) {
                    applyDashboard(res.dashboard);
                    const msg = 'Recovered Master Papers Sheet to 304/304 healthy sync.';
                    showToast(msg);
                    announce(msg);
                }
            } else if (action === 'sentry-trigger') {
                const scenario = btn.dataset.scenario || 'ojs_reviewer_crash';
                const res = await postSimulation('/api/simulations/sentry/trigger', { scenario }, btn);
                if (res && res.simulation) {
                    const rawEl = document.getElementById('sentry-raw-preview');
                    const cleanEl = document.getElementById('sentry-sanitized-preview');
                    if (rawEl) {
                        rawEl.textContent = JSON.stringify(res.simulation.raw_blocked_preview, null, 2);
                    }
                    if (cleanEl) {
                        cleanEl.textContent = JSON.stringify(res.simulation.sanitized_event, null, 2);
                    }
                    applyDashboard(res.dashboard);
                    const msg = 'EU Sentry captured scrubbed event (0 canary PII bytes persisted in SQLite or logs).';
                    showToast(msg);
                    announce(msg);
                }
            } else if (action === 'ai-failover') {
                const select = document.getElementById('ai-tool-select');
                const toolId = select instanceof HTMLSelectElement ? select.value : 'netlify-paper-check';
                const res = await postSimulation('/api/simulations/ai/failover', { tool_id: toolId }, btn);
                if (res && res.dashboard) {
                    applyDashboard(res.dashboard);
                    const active = res.simulation && res.simulation.state ? res.simulation.state.active_model : 'backup';
                    const msg = 'Caught HTTP 404 on retired model — auto-failed over to ' + String(active) + ' with zero staff downtime.';
                    showToast(msg);
                    announce(msg);
                }
            } else if (action === 'ai-swap') {
                const select = document.getElementById('ai-model-select');
                const modelId = select instanceof HTMLSelectElement ? select.value : 'gpt-4.1-mini-eu';
                const res = await postSimulation('/api/simulations/ai/swap', { model_id: modelId }, btn);
                if (res && res.dashboard) {
                    applyDashboard(res.dashboard);
                    const msg = 'Swapped all 3 connected DSRPT AI tools globally to ' + modelId + ' (0 script edits).';
                    showToast(msg);
                    announce(msg);
                }
            } else if (action === 'reset-demo') {
                const res = await postSimulation('/api/simulations/reset', {}, btn);
                if (res && res.dashboard) {
                    applyDashboard(res.dashboard);
                    const rawEl = document.getElementById('sentry-raw-preview');
                    const cleanEl = document.getElementById('sentry-sanitized-preview');
                    if (rawEl) {
                        rawEl.textContent = 'Click any crash scenario above to inspect the ephemeral synthetic Tier 2/3 payload blocked before storage.';
                    }
                    if (cleanEl) {
                        cleanEl.textContent = 'Scrubbed Tier 1 event with [REDACTED:*] placeholders and live SQLite + disk log canary scan will appear here.';
                    }
                    const msg = 'Workspace reset to calm 8/8 Healthy baseline.';
                    showToast(msg);
                    announce(msg);
                }
            }
        });
    }

    function wireToggletips() {
        if (Object.hasOwn(HTMLElement.prototype, 'popover')) {
            document.addEventListener('toggle', (event) => {
                const target = event.target;
                if (!(target instanceof HTMLElement) || !target.id || !target.hasAttribute('popover')) {
                    return;
                }
                const open = event.newState === 'open';
                document.querySelectorAll('[popovertarget="' + CSS.escape(target.id) + '"]').forEach((btn) => {
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            }, true);
            return;
        }

        const closeFallbackPopovers = () => {
            document.querySelectorAll('.toggletip-popover.is-open').forEach((node) => node.classList.remove('is-open'));
            document.querySelectorAll('[popovertarget]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
        };

        document.addEventListener('click', (event) => {
            const btn = event.target instanceof Element ? event.target.closest('[popovertarget]') : null;
            if (!(btn instanceof HTMLButtonElement)) {
                if (!(event.target instanceof Element) || !event.target.closest('.toggletip-popover')) {
                    closeFallbackPopovers();
                }
                return;
            }
            const target = document.getElementById(btn.getAttribute('popovertarget') || '');
            if (!target) {
                return;
            }
            const nextOpen = !target.classList.contains('is-open');
            closeFallbackPopovers();
            if (nextOpen) {
                target.classList.add('is-open');
                btn.setAttribute('aria-expanded', 'true');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeFallbackPopovers();
            }
        });
    }

    wireActions();
    wireTabs();
    wireToggletips();
})();
