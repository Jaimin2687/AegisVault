// AegisVault Dashboard JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Global variables
    let currentSection = 'dashboard';
    let credentials = {};
    let credentialList = [];
    let credentialManager = null;
    let scrollLockPosition = 0;
    let deletedCredentials = [];  // Stack for recovery bin

    // DOM elements
    const navItems = document.querySelectorAll('.nav-item');
    const contentSections = document.querySelectorAll('.content-section');
    const addCredentialBtn = document.getElementById('add-credential-btn');
    const settingsBtn = document.getElementById('settings-btn');
    const logoutBtn = document.getElementById('logout-btn');
    const sidebarToggle = document.getElementById('sidebar-toggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    const credentialModal = document.getElementById('credential-modal');
    const settingsModal = document.getElementById('settings-modal');
    const recoveryModal = document.getElementById('recovery-modal');
    const loadingOverlay = document.getElementById('loading-overlay');
    const recentContainer = document.getElementById('recent-credentials');
    const recoveryBinBtn = document.getElementById('recovery-bin-btn');
    const recoveryCountBadge = document.getElementById('recovery-count');

    const prefersReducedMotionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    const tiltRegistry = new WeakSet();

    if (prefersReducedMotionQuery) {
        const reduceMotionListener = () => resetAllTilts();
        if (typeof prefersReducedMotionQuery.addEventListener === 'function') {
            prefersReducedMotionQuery.addEventListener('change', reduceMotionListener);
        } else if (typeof prefersReducedMotionQuery.addListener === 'function') {
            prefersReducedMotionQuery.addListener(reduceMotionListener);
        }
    }

    // Initialize the application
    initializeApp();
    registerStaticTilts();

    // Prevent double submissions when saving credentials
    let isSavingCredential = false;

    // Navigation
    navItems.forEach(item => {
        item.addEventListener('click', function(e) {
            e.preventDefault();
            const section = this.getAttribute('data-section');
            switchSection(section);
            closeSidebar();
        });
    });

    // Modal controls
    addCredentialBtn.addEventListener('click', () => openCredentialModal());
    // Attach settings button handler defensively; if element wasn't found, fall back to delegated click
    if (settingsBtn) {
        settingsBtn.addEventListener('click', (e) => { e.preventDefault(); openSettingsModal(); });
    } else {
        console.warn('settings-btn not found during init; attaching delegated click handler');
        document.addEventListener('click', (e) => {
            const target = e.target.closest && e.target.closest('#settings-btn');
            if (target) {
                e.preventDefault();
                openSettingsModal();
            }
        });
    }
    logoutBtn.addEventListener('click', logout);

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => toggleSidebar());
    }

    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', () => closeSidebar());
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    window.addEventListener('resize', handleViewportResize);

    // Modal close handlers
    document.querySelectorAll('.modal-close').forEach(closeBtn => {
        closeBtn.addEventListener('click', closeModal);
    });

    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeModal();
        }
    });

    // Form handlers
    document.getElementById('credential-form').addEventListener('submit', handleCredentialSubmit);

    // Search and filter handlers
    document.getElementById('credential-search').addEventListener('input', filterCredentials);
    document.getElementById('sort-select').addEventListener('change', sortCredentials);
    document.getElementById('algorithm-select').addEventListener('change', sortCredentials);

    // Password generator
    const passwordLengthInput = document.getElementById('password-length');
    const generateBtn = document.getElementById('generate-btn');
    const copyPasswordBtn = document.getElementById('copy-password-btn');
    
    if (passwordLengthInput) {
        passwordLengthInput.addEventListener('input', updateLengthValue);
    }
    if (generateBtn) {
        generateBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            generatePassword();
        });
    }
    if (copyPasswordBtn) {
        copyPasswordBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            copyGeneratedPassword();
        });
    }

    // Export handlers
    document.getElementById('export-json-btn').addEventListener('click', exportAsJSON);
    document.getElementById('export-csv-btn').addEventListener('click', exportAsCSV);

    // Settings handlers
    document.getElementById('clear-data-btn').addEventListener('click', clearAllData);
    // Performance button/handler removed per user request

    syncSidebarForViewport();

    // Initialize application
    async function initializeApp() {
        showLoading();

        try {
            // Check authentication
            const authResponse = await fetch('dashboard.php?action=check_auth', { credentials: 'same-origin' });
            const authData = await authResponse.json();

            if (!authData.success) {
                window.location.href = 'login.html';
                return;
            }

            // Initialize credential manager
            await initializeCredentialManager();


            // Load initial data
            await loadDashboardData();

            // Load credentials for all sections
            await loadCredentials();

            // Load recent activity and update stats
            await loadRecent();
            await updateStats();

            // Apply persisted settings (theme, animations)
            applySettingsOnLoad();

            // Start inactivity auto-lock tracker
            startActivityTracker();

            hideLoading();

            // Start periodic stats polling (near real-time updates)
            startStatsPolling();

        } catch (error) {
            console.error('Initialization error:', error);
            showToast('Failed to initialize application', 'error');
            hideLoading();
        }
    }

    // ------------------------
    // 3D tilt & motion helpers
    // ------------------------
    function animationsAllowed() {
        if (document.body.classList.contains('disable-animations')) return false;
        if (prefersReducedMotionQuery && prefersReducedMotionQuery.matches) return false;
        return true;
    }

    function registerStaticTilts() {
        document.querySelectorAll('[data-tilt]').forEach(registerTilt);
    }

    function toggleSidebar() {
        if (!sidebar) return;
        if (sidebar.classList.contains('show')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    }

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('show');
        document.body.classList.add('sidebar-open');
        if (sidebarToggle) {
            sidebarToggle.setAttribute('aria-expanded', 'true');
        }

        if (sidebarOverlay) {
            sidebarOverlay.hidden = false;
            requestAnimationFrame(() => sidebarOverlay.classList.add('active'));
        }
    }

    function closeSidebar(instant = false) {
        if (!sidebar) return;
        sidebar.classList.remove('show');
        document.body.classList.remove('sidebar-open');
        if (sidebarToggle) {
            sidebarToggle.setAttribute('aria-expanded', 'false');
        }

        if (sidebarOverlay) {
            sidebarOverlay.classList.remove('active');
            if (instant) {
                sidebarOverlay.hidden = true;
            } else {
                setTimeout(() => {
                    if (!sidebar.classList.contains('show')) {
                        sidebarOverlay.hidden = true;
                    }
                }, 260);
            }
        }
    }

    function handleViewportResize() {
        syncSidebarForViewport();
    }

    function syncSidebarForViewport() {
        const isDesktop = window.matchMedia('(min-width: 1025px)').matches;
        if (isDesktop) {
            closeSidebar(true);
        }
    }

    function setCredentialData(data) {
        const normalized = [];

        if (Array.isArray(data)) {
            data.forEach(item => {
                if (!item || !item.service) return;
                normalized.push({ ...item, service: item.service });
            });
        } else if (data && typeof data === 'object') {
            Object.entries(data).forEach(([service, cred]) => {
                if (!service) return;
                normalized.push({ ...(cred || {}), service });
            });
        }

        credentials = {};
        normalized.forEach(item => {
            credentials[item.service] = item;
        });

        credentialList = Object.values(credentials);
    }

    function upsertCredential(credential) {
        if (!credential || !credential.service) return;
        credentials[credential.service] = credential;
        const idx = credentialList.findIndex(item => item.service === credential.service);
        if (idx >= 0) {
            credentialList[idx] = credential;
        } else {
            credentialList.push(credential);
        }
    }

    function removeCredential(service) {
        if (!service) return;
        delete credentials[service];
        credentialList = credentialList.filter(item => item.service !== service);
    }

    function registerTilt(element) {
        if (!element || tiltRegistry.has(element)) return;
        tiltRegistry.add(element);

        let rafId = null;

        const reset = () => {
            if (rafId) cancelAnimationFrame(rafId);
            element.style.transform = '';
            element.classList.remove('is-tilting');
        };

        const updateTilt = (event) => {
            if (!animationsAllowed()) {
                reset();
                return;
            }

            const rect = element.getBoundingClientRect();
            if (!rect.width || !rect.height) return;

            const clientX = typeof event.clientX === 'number' ? event.clientX : rect.left + rect.width / 2;
            const clientY = typeof event.clientY === 'number' ? event.clientY : rect.top + rect.height / 2;

            const relativeX = (clientX - rect.left) / rect.width - 0.5;
            const relativeY = (clientY - rect.top) / rect.height - 0.5;

            if (rafId) cancelAnimationFrame(rafId);
            rafId = requestAnimationFrame(() => {
                const rotateX = (-relativeY * 16).toFixed(2);
                const rotateY = (relativeX * 18).toFixed(2);
                element.style.transform = `perspective(1100px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) scale3d(1.02, 1.02, 1.02)`;
            });

            element.classList.add('is-tilting');
        };

        element.addEventListener('pointermove', updateTilt, { passive: true });
        element.addEventListener('pointerenter', updateTilt, { passive: true });
        element.addEventListener('pointerleave', reset);
        element.addEventListener('pointercancel', reset);
        element.addEventListener('touchend', reset);
    }

    function resetAllTilts() {
        document.querySelectorAll('[data-tilt]').forEach(el => {
            el.style.transform = '';
            el.classList.remove('is-tilting');
        });
    }

    // ------------------------
    // Settings application
    // ------------------------
    function applySettingsOnLoad() {
        const settings = loadSettings();
        // Theme
        applyTheme(settings.theme || 'system');

        // Animations
            if (!settings.enableAnimations) {
                document.body.classList.add('disable-animations');
                resetAllTilts();
            } else {
                document.body.classList.remove('disable-animations');
                registerStaticTilts();
            }

        // itemsPerPage could be used elsewhere; store globally
        window.AEGIS_ITEMS_PER_PAGE = settings.itemsPerPage || 20;
    }

    function applyTheme(theme) {
        // theme: 'system'|'light'|'dark'
        if (theme === 'system') {
            document.body.classList.remove('theme-dark');
            // Respect prefers-color-scheme
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.body.classList.add('theme-dark');
            }
        } else if (theme === 'dark') {
            document.body.classList.add('theme-dark');
        } else {
            document.body.classList.remove('theme-dark');
        }
    }

    // ------------------------
    // Auto-lock / inactivity tracker
    // ------------------------
    let inactivityTimer = null;
    let activityEvents = ['mousemove', 'keydown', 'mousedown', 'touchstart'];
    let activityResetHandler = null;

    function startActivityTracker() {
        // Clear if running
        stopActivityTracker();
        const settings = loadSettings();
        if (!settings.autoLock) return; // disabled

        const timeoutMinutes = parseInt(settings.lockTimeout || 15, 10);
        const timeoutMs = Math.max(1, timeoutMinutes) * 60 * 1000;

        // keep a stable handler reference so we can remove listeners later
        activityResetHandler = () => {
            if (inactivityTimer) clearTimeout(inactivityTimer);
            inactivityTimer = setTimeout(() => { performLock(); }, timeoutMs);
        };

        activityEvents.forEach(ev => window.addEventListener(ev, activityResetHandler));
        // initialize
        activityResetHandler();
    }

    function stopActivityTracker() {
        if (inactivityTimer) clearTimeout(inactivityTimer);
        if (activityResetHandler) {
            activityEvents.forEach(ev => window.removeEventListener(ev, activityResetHandler));
            activityResetHandler = null;
        }
        inactivityTimer = null;
    }

    async function performLock() {
        // For security, perform a logout so sessions and keys are cleared.
        showToast('Auto-lock triggered — logging out for security', 'warning');
        // small delay to show toast
        setTimeout(async () => {
            try { await logout(); }
            catch (e) { window.location.href = 'login.html'; }
        }, 800);
    }

    // Stats polling control
    let statsPollInterval = null;
    function startStatsPolling(intervalMs = 5000) {
        if (statsPollInterval) return;
        // initial immediate fetch
        updateStats();
    // detailed DS metrics UI removed per user request
        statsPollInterval = setInterval(() => {
            updateStats();
        }, intervalMs);
    }

    function stopStatsPolling() {
        if (statsPollInterval) {
            clearInterval(statsPollInterval);
            statsPollInterval = null;
        }
    }

    async function initializeCredentialManager() {
    const response = await fetch('dashboard.php?action=init_manager', { credentials: 'same-origin' });

        // If server returned non-JSON (PHP warning/notice), capture text for debugging
        const contentType = response.headers.get('content-type') || '';
        if (!response.ok) {
            const txt = await response.text().catch(() => '');
            throw new Error(`Init request failed: ${response.status} ${response.statusText} ${txt}`);
        }

        if (!contentType.includes('application/json')) {
            const txt = await response.text().catch(() => '');
            throw new Error(`Init returned non-JSON response: ${txt}`);
        }

        let data;
        try {
            data = await response.json();
        } catch (e) {
            const txt = await response.text().catch(() => '');
            throw new Error('Failed to parse init JSON: ' + txt);
        }

        if (data && data.success) {
            credentialManager = data.manager;
        } else {
            throw new Error(data && data.message ? data.message : 'Failed to initialize credential manager');
        }
    }

    // Load recent credentials from backend and render as table
    async function loadRecent() {
        try {
            const resp = await fetch('dashboard.php?action=get_activities&limit=15', { credentials: 'same-origin' });
            const data = await resp.json();
            if (data.success && data.activities) {
                renderRecentActivity(data.activities);
            } else {
                renderRecentActivity([]);
            }
        } catch (err) {
            console.error('Failed to load recent activities', err);
            renderRecentActivity([]);
        }
    }

    // Record access helper - not critical if it fails
    async function recordAccess(service) {
        if (!service) return;
        try {
            const resp = await fetch('dashboard.php?action=record_access', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ service })
            });
            const data = await resp.json().catch(() => null);
            if (data && data.success) {
                // Update local cache so UI reflects the change immediately
                const cred = data.credential || {};
                if (!cred.service) cred.service = service;
                upsertCredential(cred);

                // Re-render main lists and recent area
                renderCredentials('credentials');
                renderFavorites();
                renderGroups();

                // Refresh recent and stats (server canonical)
                await loadRecent();
                await updateStats();
            } else {
                console.debug('recordAccess failed or returned no data', data);
            }
        } catch (err) {
            // non-fatal
            console.debug('Failed to record access', err);
        }
    }

    // Record copy activity helper
    async function recordCopyActivity(service, copyType = 'password') {
        if (!service) return;
        try {
            const resp = await fetch('dashboard.php?action=record_copy', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ service, copyType })
            });
            const data = await resp.json().catch(() => null);
            if (data && data.success) {
                // Reload recent activity to show the copy action
                await loadRecent();
            }
        } catch (err) {
            console.debug('Failed to record copy activity', err);
        }
    }

    async function loadDashboardData() {
    const response = await fetch('dashboard.php?action=get_stats', { credentials: 'same-origin' });
        const data = await response.json();

        if (data.success) {
            updateDashboardStats(data.stats);
        }
    }

    async function loadCredentials() {
    const response = await fetch('dashboard.php?action=get_credentials', { credentials: 'same-origin' });
        const data = await response.json();

        if (data.success) {
            setCredentialData(data.credentials);
            renderCredentials('credentials');
            renderFavorites();
            renderGroups();
        }
    }

    function updateDashboardStats(stats) {
        document.getElementById('dashboard-total').textContent = stats.total || 0;
        document.getElementById('dashboard-favorites').textContent = stats.favorites || 0;
        document.getElementById('dashboard-groups').textContent = Object.keys(stats.groups || {}).length;
        document.getElementById('dashboard-recent').textContent = stats.recent || 0;
    }

    function updateStats() {
        // Fetch stats from backend to keep UI in sync
        fetch('dashboard.php?action=get_stats', { credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const stats = data.stats;
                    document.getElementById('dashboard-total').textContent = stats.total || 0;
                    document.getElementById('dashboard-favorites').textContent = stats.favorites || 0;
                    document.getElementById('dashboard-groups').textContent = Object.keys(stats.groups || {}).length;
                    document.getElementById('dashboard-recent').textContent = stats.recent || 0;

                    // Sidebar DS metrics removed per user request
                }
            })
            .catch(err => console.error('Failed to fetch stats', err));
    }

    // Data-structure metrics removed by user request; performance endpoint left intact for diagnostics

    function switchSection(section) {
        // Update navigation
        navItems.forEach(item => item.classList.remove('active'));
        document.querySelector(`[data-section="${section}"]`).classList.add('active');

        // Update content
        contentSections.forEach(content => content.classList.remove('active'));
        document.getElementById(`${section}-section`).classList.add('active');

        currentSection = section;

        // Load section-specific data
        if (section === 'credentials') {
            renderCredentials('credentials');
        } else if (section === 'favorites') {
            renderFavorites();
        } else if (section === 'groups') {
            renderGroups();
        }
    }

    function renderCredentials(containerId) {
        const container = document.getElementById(`${containerId}-list`);
        container.innerHTML = '';

        if (!credentialList.length) {
            container.innerHTML = '<div class="empty-state">No credentials found. Add your first credential!</div>';
            return;
        }

        credentialList.forEach((credential) => {
            const card = createCredentialCard(credential.service, credential);
            container.appendChild(card);
        });

        // Ensure credential action delegation is attached once
        // (listener attached when the module initialized via the code near the delegation setup)
    }

    // Utility to escape HTML in attribute values
    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function createCredentialCard(service, credential) {
        const card = document.createElement('div');
        card.className = 'credential-card';
        card.setAttribute('data-tilt', '');
        const badges = [];

        if (credential.group) {
            badges.push(`<span class="credential-badge"><i class="fas fa-layer-group"></i>${escapeHtml(credential.group)}</span>`);
        }

        if (credential.favorite) {
            badges.push('<span class="credential-badge"><i class="fas fa-star"></i>Priority</span>');
        }

        const metaHtml = badges.length ? `<div class="credential-meta">${badges.join('')}</div>` : '';

        card.innerHTML = `
            <div class="credential-header">
                <div class="credential-service">${service}</div>
                <div class="credential-actions">
                        <button type="button" class="action-btn" data-action="edit" data-service="${escapeHtml(service)}" title="Edit" aria-label="Edit ${escapeHtml(service)} credential">
                        <i class="fas fa-edit"></i>
                    </button>
                        <button type="button" class="action-btn" data-action="copy" data-service="${escapeHtml(service)}" title="Copy Password" aria-label="Copy password for ${escapeHtml(service)}">
                        <i class="fas fa-copy"></i>
                    </button>
                        <button type="button" class="action-btn btn-danger" data-action="delete" data-service="${escapeHtml(service)}" title="Delete" aria-label="Delete ${escapeHtml(service)} credential">
                        <i class="fas fa-trash"></i>
                    </button>
                        <button type="button" class="action-btn" data-action="toggle-favorite" data-service="${escapeHtml(service)}" title="Toggle Favorite" aria-label="Toggle favorite for ${escapeHtml(service)}">
                        <i class="fas fa-star ${credential.favorite ? 'favorite-on' : 'favorite-off'}"></i>
                    </button>
                </div>
            </div>
            ${metaHtml}
            <div class="credential-info">
                <div><i class="fas fa-user-secret"></i><span class="credential-label">Identifier</span><span class="credential-value">${escapeHtml(credential.username || 'N/A')}</span></div>
                ${credential.password ? `<div><i class="fas fa-asterisk"></i><span class="credential-label">Cipher</span><span class="credential-value">${'•'.repeat(Math.min(credential.password.length, 12))}</span></div>` : ''}
                ${credential.url ? `<div><i class="fas fa-link"></i><span class="credential-label">Link</span><span class="credential-value"><a href="${escapeHtml(credential.url)}" target="_blank" rel="noopener" class="credential-link">${escapeHtml(credential.url)}</a></span></div>` : ''}
                ${credential.notes ? `<div><i class="fas fa-comment-dots"></i><span class="credential-label">Briefing</span><span class="credential-value">${escapeHtml(credential.notes)}</span></div>` : ''}
            </div>
        `;
        registerTilt(card);
        return card;
    }

    function renderFavorites() {
        const container = document.getElementById('favorites-list');
        container.innerHTML = '';

        const favorites = Object.entries(credentials).filter(([_, cred]) => cred.favorite);

        if (favorites.length === 0) {
            container.innerHTML = '<div class="empty-state">No favorite credentials yet.</div>';
            return;
        }

        favorites.forEach(([service, credential]) => {
            const card = createCredentialCard(service, credential);
            container.appendChild(card);
        });
    }

    function renderGroups() {
        const container = document.getElementById('groups-list');
        container.innerHTML = '';

        const groups = {};
        Object.entries(credentials).forEach(([service, credential]) => {
            const group = credential.group || 'ungrouped';
            if (!groups[group]) groups[group] = [];
            groups[group].push(service);
        });

        Object.entries(groups).forEach(([group, services]) => {
            const card = document.createElement('div');
            card.className = 'group-card';
            card.setAttribute('data-tilt', '');
            card.onclick = () => filterByGroup(group);
            card.innerHTML = `
                <div class="group-icon">
                    <i class="fas fa-folder"></i>
                </div>
                <div class="group-name">${group === 'ungrouped' ? 'Ungrouped' : group}</div>
                <div class="group-count">${services.length} credentials</div>
            `;
            registerTilt(card);
            container.appendChild(card);
        });
    }

    function renderRecentActivity(activities) {
        if (!recentContainer) {
            return;
        }

        recentContainer.innerHTML = '';

        if (!activities || activities.length === 0) {
            recentContainer.innerHTML = '<div class="empty-state"><i class="fas fa-inbox"></i><p>No recent activity</p></div>';
            return;
        }

        const timeline = document.createElement('div');
        timeline.className = 'activity-timeline';

        activities.forEach((activity, index) => {
            const item = document.createElement('div');
            item.className = 'activity-item';

            const timestamp = activity.timestamp ? new Date(activity.timestamp * 1000) : new Date();
            const timeAgo = getTimeAgoActivity(timestamp);

            // Get action icon and label
            const actionInfo = getActionInfo(activity.action);
            const metadata = activity.metadata || {};

            item.innerHTML = `
                <div class="activity-marker">
                    <i class="fas ${actionInfo.icon}"></i>
                </div>
                <div class="activity-content">
                    <div class="activity-header">
                        <span class="activity-action ${actionInfo.class}">${actionInfo.label}</span>
                        <span class="activity-service">${escapeHtml(activity.service || 'Unknown')}</span>
                    </div>
                    <div class="activity-details">
                        ${metadata.group ? `<span class="detail-tag">Group: ${escapeHtml(metadata.group)}</span>` : ''}
                        ${metadata.username ? `<span class="detail-tag">User: ${escapeHtml(metadata.username)}</span>` : ''}
                        ${metadata.copyType ? `<span class="detail-tag">Copied: ${escapeHtml(metadata.copyType)}</span>` : ''}
                    </div>
                    <div class="activity-time">${timeAgo}</div>
                </div>
            `;

            timeline.appendChild(item);
        });

        recentContainer.appendChild(timeline);
    }

    function getActionInfo(action) {
        const actions = {
            'created': { icon: 'fa-plus-circle', label: 'Created', class: 'action-create' },
            'edited': { icon: 'fa-edit', label: 'Edited', class: 'action-edit' },
            'deleted': { icon: 'fa-trash', label: 'Deleted', class: 'action-delete' },
            'favorited': { icon: 'fa-star', label: 'Marked as Favorite', class: 'action-favorite' },
            'unfavorited': { icon: 'fa-star-o', label: 'Removed from Favorites', class: 'action-unfavorite' },
            'copied': { icon: 'fa-copy', label: 'Copied', class: 'action-copy' },
            'accessed': { icon: 'fa-eye', label: 'Accessed', class: 'action-access' },
            'restored': { icon: 'fa-undo', label: 'Restored', class: 'action-restore' }
        };

        return actions[action] || { icon: 'fa-circle', label: action, class: 'action-default' };
    }

    function getTimeAgoActivity(timestamp) {
        const now = new Date();
        const diff = now - timestamp;
        const seconds = Math.floor(diff / 1000);
        const minutes = Math.floor(seconds / 60);
        const hours = Math.floor(minutes / 60);
        const days = Math.floor(hours / 24);

        if (seconds < 60) return 'just now';
        if (minutes < 60) return `${minutes}m ago`;
        if (hours < 24) return `${hours}h ago`;
        if (days < 7) return `${days}d ago`;
        return timestamp.toLocaleDateString();
    }

    function renderRecentCredentialsTable(recent) {
        if (!recentContainer) {
            return;
        }

        recentContainer.innerHTML = '';

        if (!recent || recent.length === 0) {
            recentContainer.innerHTML = '<div class="empty-state">No recent activity.</div>';
            return;
        }

        const table = document.createElement('table');
        table.className = 'recent-table';
        const thead = document.createElement('thead');
        thead.innerHTML = `<tr><th>Service</th><th>Username</th><th>Group</th><th>Last Accessed</th><th>Favorite</th><th>Actions</th></tr>`;
        table.appendChild(thead);

        const tbody = document.createElement('tbody');
        recent.forEach(cred => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${escapeHtml(cred.service || '')}</td>
                <td>${escapeHtml(cred.username || '')}</td>
                <td>${escapeHtml(cred.group || '')}</td>
                <td>${cred.lastAccessed ? new Date(cred.lastAccessed * 1000).toLocaleString() : '—'}</td>
                <td>${cred.favorite ? '<i class="fas fa-star favorite-on"></i>' : '<i class="fas fa-star favorite-off"></i>'}</td>
                <td>
                    <button type="button" class="btn-small action-btn" data-action="edit" data-service="${escapeHtml(cred.service)}">Edit</button>
                    <button type="button" class="btn-small action-btn" data-action="copy" data-service="${escapeHtml(cred.service)}">Copy</button>
                    <button type="button" class="btn-small btn-danger action-btn" data-action="delete" data-service="${escapeHtml(cred.service)}">Delete</button>
                    <button type="button" class="btn-small action-btn" data-action="toggle-favorite" data-service="${escapeHtml(cred.service)}">Toggle ★</button>
                </td>
            `;
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        recentContainer.appendChild(table);
    }

    async function handleRecentAction(e) {
        const btn = e.target.closest('.action-btn');
        if (!btn) return;
        const action = btn.getAttribute('data-action');
        const service = unescapeHtml(btn.getAttribute('data-service'));
        if (!action || !service) return;

        if (action === 'edit') {
            const credential = credentials[service];
            if (credential) {
                openCredentialModal({ service, ...credential });
                recordAccess(service);
            }
            return;
        }

        if (action === 'copy') {
            const credential = credentials[service];
            if (credential && credential.password) {
                try {
                    await navigator.clipboard.writeText(credential.password);
                    showToast('Password copied to clipboard', 'success');
                    
                    // Record copy activity
                    await recordCopyActivity(service, 'password');
                    await recordAccess(service);
                } catch (err) {
                    showToast('Failed to copy password', 'error');
                }
            }
            return;
        }

        if (action === 'delete') {
            if (!confirm(`Are you sure you want to delete the credential for "${service}"?`)) return;
            try {
                const response = await fetch('dashboard.php?action=delete_credential', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ service })
                });
                const data = await response.json();
                if (data.success) {
                    removeCredential(service);
                    renderCredentials('credentials');
                    renderFavorites();
                    renderGroups();
                    await loadRecent();
                    await updateStats();
                    showToast('Credential deleted', 'success');
                } else {
                    showToast(data.message || 'Failed to delete credential', 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Failed to delete credential', 'error');
            }
            return;
        }

        if (action === 'toggle-favorite') {
            await handleCredentialFavoriteToggle(service);
        }
    }

    function lockScroll() {
        if (document.body.classList.contains('modal-open')) {
            return;
        }
        scrollLockPosition = window.scrollY || window.pageYOffset || 0;
        document.body.style.top = `-${scrollLockPosition}px`;
        document.body.classList.add('modal-open');
    }

    function unlockScroll() {
        if (!document.body.classList.contains('modal-open')) {
            return;
        }
        document.body.classList.remove('modal-open');
        const offset = scrollLockPosition || Math.abs(parseInt(document.body.style.top || '0', 10));
        document.body.style.removeProperty('top');
        window.scrollTo(0, offset || 0);
        scrollLockPosition = 0;
    }

    function resetModalScroll(modal) {
        scrollModalToTop(modal, 'auto');
    }

    function scrollModalToTop(modal, behavior = 'auto') {
        if (!modal) return;
        const targets = [];
        const modalContent = modal.querySelector('.modal-content');
        const modalBody = modal.querySelector('.modal-body');

        if (modalContent) targets.push(modalContent);
        if (modalBody && modalBody !== modalContent) targets.push(modalBody);

        targets.forEach(element => {
            if (!element) return;
            if (typeof element.scrollTo === 'function') {
                try {
                    element.scrollTo({ top: 0, behavior });
                } catch (err) {
                    element.scrollTop = 0;
                }
            } else {
                element.scrollTop = 0;
            }
        });
    }

    function focusFirstField(modal) {
        if (!modal) return;
        const firstField = modal.querySelector('input, select, textarea');
        if (firstField) {
            try {
                firstField.focus({ preventScroll: true });
            } catch (err) {
                firstField.focus();
            }
        }
    }

    function openCredentialModal(credential = null) {
        const modal = document.getElementById('credential-modal');
        const form = document.getElementById('credential-form');
        const title = document.getElementById('modal-title');

        if (credential) {
            title.textContent = 'Edit Credential';
            populateCredentialForm(credential);
        } else {
            title.textContent = 'Add Credential';
            form.reset();
        }

        lockScroll();
        modal.classList.add('show');
        scrollModalToTop(modal, 'smooth');
        focusFirstField(modal);
    }

    // Open Settings modal and populate controls from saved settings (localStorage)
    function openSettingsModal() {
        const modal = document.getElementById('settings-modal');
        // Load saved settings
        const settings = loadSettings();
        const autoLockEl = document.getElementById('auto-lock');
        const lockTimeoutEl = document.getElementById('lock-timeout');

        // Basic security settings
        if (autoLockEl) autoLockEl.checked = !!settings.autoLock;
        if (lockTimeoutEl) lockTimeoutEl.value = settings.lockTimeout || 15;

        // Appearance & general settings
        const themeEl = document.getElementById('theme-select');
        const animEl = document.getElementById('enable-animations');
        const itemsEl = document.getElementById('items-per-page');
        const exportEl = document.getElementById('export-default');

        if (themeEl) themeEl.value = settings.theme || 'system';
        if (animEl) animEl.checked = !!settings.enableAnimations;
        if (itemsEl) itemsEl.value = settings.itemsPerPage || 20;
        if (exportEl) exportEl.value = settings.exportDefault || 'json';

        // Enable/disable timeout input based on checkbox
        if (autoLockEl && lockTimeoutEl) {
            lockTimeoutEl.disabled = !autoLockEl.checked;
            // avoid adding duplicate listeners by removing any previous inline handler
            autoLockEl.onchange = () => { lockTimeoutEl.disabled = !autoLockEl.checked; };
        }

        // Lock Now button
        const lockNowBtn = document.getElementById('lock-now-btn');
        if (lockNowBtn) {
            lockNowBtn.onclick = (e) => {
                e.preventDefault();
                // close modal then perform lock
                closeModal();
                performLock();
            };
        }

        lockScroll();
        modal.classList.add('show');
        scrollModalToTop(modal, 'smooth');
        focusFirstField(modal);
    }

    function loadSettings() {
        try {
            const raw = localStorage.getItem('aegis_settings');
            if (!raw) return { autoLock: false, lockTimeout: 15 };
            const parsed = JSON.parse(raw);
            // normalize keys and provide defaults for new settings
            return {
                autoLock: !!parsed.autoLock,
                lockTimeout: parsed.lockTimeout || 15,
                theme: parsed.theme || 'system',
                enableAnimations: parsed.enableAnimations !== false,
                itemsPerPage: parsed.itemsPerPage || 20,
                exportDefault: parsed.exportDefault || 'json'
            };
        } catch (e) {
            console.error('Failed to load settings', e);
            return { autoLock: false, lockTimeout: 15 };
        }
    }

    function saveSettings() {
        const autoLockEl = document.getElementById('auto-lock');
        const lockTimeoutEl = document.getElementById('lock-timeout');
        const themeEl = document.getElementById('theme-select');
        const animEl = document.getElementById('enable-animations');
        const itemsEl = document.getElementById('items-per-page');
        const exportEl = document.getElementById('export-default');
        const settings = {
            autoLock: !!(autoLockEl && autoLockEl.checked),
            lockTimeout: parseInt((lockTimeoutEl && lockTimeoutEl.value) || 15, 10)
        };

        // extra options
        settings.theme = (themeEl && themeEl.value) ? themeEl.value : 'system';
        settings.enableAnimations = !!(animEl && animEl.checked);
        settings.itemsPerPage = parseInt((itemsEl && itemsEl.value) || 20, 10);
        settings.exportDefault = (exportEl && exportEl.value) ? exportEl.value : 'json';

        try {
            localStorage.setItem('aegis_settings', JSON.stringify(settings));
            showToast('Settings saved', 'success');
            // apply immediately
            applyTheme(settings.theme);
            if (!settings.enableAnimations) {
                document.body.classList.add('disable-animations');
                resetAllTilts();
            } else {
                document.body.classList.remove('disable-animations');
                registerStaticTilts();
            }
            window.AEGIS_ITEMS_PER_PAGE = settings.itemsPerPage;
            // restart activity tracker with new settings
            stopActivityTracker();
            startActivityTracker();
            closeModal();
        } catch (e) {
            console.error('Failed to save settings', e);
            showToast('Failed to save settings', 'error');
        }
    }

    function closeModal() {
        document.querySelectorAll('.modal').forEach(modal => {
            modal.classList.remove('show');
        });
        if (document.body.classList.contains('modal-open')) {
            unlockScroll();
        }
    }

    // Attach Cancel button event listener (use event listener instead of inline onclick)
    const credentialCancelBtn = document.getElementById('credential-cancel-btn');
    if (credentialCancelBtn) {
        credentialCancelBtn.addEventListener('click', closeModal);
    }

    // Settings modal buttons
    const settingsSaveBtn = document.getElementById('settings-save-btn');
    if (settingsSaveBtn) settingsSaveBtn.addEventListener('click', saveSettings);

    const settingsCancelBtn = document.getElementById('settings-cancel-btn');
    if (settingsCancelBtn) settingsCancelBtn.addEventListener('click', closeModal);

    function populateCredentialForm(credential) {
        document.getElementById('credential-id').value = credential.service;
        document.getElementById('service-name').value = credential.service;
        document.getElementById('username').value = credential.username || '';
        document.getElementById('password').value = credential.password || '';
        document.getElementById('group').value = credential.group || '';
        document.getElementById('url').value = credential.url || '';
        document.getElementById('notes').value = credential.notes || '';
        document.getElementById('favorite').checked = credential.favorite || false;
    }

    async function handleCredentialSubmit(e) {
        e.preventDefault();
        if (isSavingCredential) return; // ignore duplicate submits
        isSavingCredential = true;

        const formData = new FormData(e.target);
        const credentialData = {
            service: formData.get('service'),
            // FormData uses the input's name attribute; hidden input's name is 'id'
            original_service: formData.get('id') || '',
            username: formData.get('username'),
            password: formData.get('password'),
            group: formData.get('group'),
            url: formData.get('url'),
            notes: formData.get('notes'),
            favorite: formData.get('favorite') === 'on'
        };

        showLoading();

        const submitBtn = e.target.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        let handled = false;
        try {
            const response = await fetch('dashboard.php?action=save_credential', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(credentialData)
            });

            // Try to parse JSON; if parsing fails we'll handle in catch
            const result = await response.json();

            if (result && result.success) {
                handled = true;
                e.target.reset();
                closeModal();
                showToast(result.message || 'Credential saved successfully', 'success');
                await loadCredentials();
                await loadRecent();
                await updateStats();
            } else {
                handled = true;
                showToast(result.message || 'Failed to save credential', 'error');
            }
        } catch (error) {
            console.error('Error saving credential:', error);
            if (!handled) {
                showToast('Failed to save credential', 'error');
            }
        } finally {
            if (submitBtn) submitBtn.disabled = false;
            hideLoading();
            isSavingCredential = false;
        }
    }

    function filterCredentials() {
        // Realtime filter by service name only (case-insensitive)
        const searchTerm = (document.getElementById('credential-search').value || '').trim().toLowerCase();
        const container = document.getElementById('credentials-list');
        if (!container) return;

        // If no search term, show all; otherwise hide those that don't match service name
        Array.from(container.children).forEach(card => {
            const svcEl = card.querySelector('.credential-service');
            const service = svcEl ? svcEl.textContent.trim().toLowerCase() : '';
            if (!searchTerm || service.includes(searchTerm)) {
                card.style.display = '';
            } else {
                card.style.display = 'none';
            }
        });

        // After filtering, re-apply sorting to visible items to keep order consistent
        sortCredentials();
    }

    function sortCredentials() {
        const sortBy = (document.getElementById('sort-select') && document.getElementById('sort-select').value) || 'service';
        const algorithm = (document.getElementById('algorithm-select') && document.getElementById('algorithm-select').value) || 'quick';
        const container = document.getElementById('credentials-list');
        if (!container) return;

        // Build an array of visible services and their credential objects
        const visibleCards = Array.from(container.querySelectorAll('.credential-card')).filter(c => c.style.display !== 'none');
        const entries = visibleCards.map(card => {
            const svc = (card.querySelector('.credential-service') && card.querySelector('.credential-service').textContent) || '';
            return { service: svc, card };
        });

        // Sorting functions
        const cmpService = (a, b) => a.service.localeCompare(b.service, undefined, { sensitivity: 'base' });
        const cmpGroup = (a, b) => {
            const aGroup = (credentials[a.service] && credentials[a.service].group) || '';
            const bGroup = (credentials[b.service] && credentials[b.service].group) || '';
            return aGroup.localeCompare(bGroup, undefined, { sensitivity: 'base' }) || cmpService(a, b);
        };
        const cmpDate = (a, b) => {
            const aDate = (credentials[a.service] && (credentials[a.service].lastAccessed || credentials[a.service].updatedAt)) || 0;
            const bDate = (credentials[b.service] && (credentials[b.service].lastAccessed || credentials[b.service].updatedAt)) || 0;
            // newer first
            return (bDate - aDate) || cmpService(a, b);
        };

        // Choose comparator
        let comparator = cmpService;
        if (sortBy === 'group') comparator = cmpGroup;
        else if (sortBy === 'date') comparator = cmpDate;

        // Optionally simulate different algorithms (demo only)
        if (algorithm === 'bubble') {
            // simple bubble sort for small arrays
            for (let i = 0; i < entries.length; i++) {
                for (let j = 0; j < entries.length - 1 - i; j++) {
                    if (comparator(entries[j], entries[j + 1]) > 0) {
                        const tmp = entries[j]; entries[j] = entries[j + 1]; entries[j + 1] = tmp;
                    }
                }
            }
        } else {
            // quick/native sort
            entries.sort(comparator);
        }

        // Animated reorder: fade-out, reorder DOM, fade-in (simple approach)
        container.classList.add('reordering');
        // small timeout to allow CSS transition out
        setTimeout(() => {
            const fragment = document.createDocumentFragment();
            entries.forEach(ent => {
                fragment.appendChild(ent.card);
            });
            // append any hidden cards (that were filtered out) after visible ones to preserve them
            Array.from(container.querySelectorAll('.credential-card')).forEach(c => {
                if (c.style.display === 'none') fragment.appendChild(c);
            });

            // replace children
            container.innerHTML = '';
            container.appendChild(fragment);

            // trigger fade-in
            requestAnimationFrame(() => {
                container.classList.remove('reordering');
                // add entrance class for cards
                container.querySelectorAll('.credential-card').forEach((c, idx) => {
                    c.classList.add('card-enter');
                    // staggered removal of enter class
                    setTimeout(() => c.classList.remove('card-enter'), 300 + idx * 30);
                });
            });
        }, 80);

        showToast(`Sorted by ${sortBy} (${algorithm})`, 'info');
    }


    function updateLengthValue() {
        const length = document.getElementById('password-length').value;
        const valueDisplay = document.getElementById('length-value');
        if (valueDisplay) {
            valueDisplay.textContent = length;
        }
    }

    async function generatePassword() {
        try {
            const lengthInput = document.getElementById('password-length');
            const uppercaseInput = document.getElementById('gen-uppercase');
            const numbersInput = document.getElementById('gen-numbers');
            const symbolsInput = document.getElementById('gen-symbols');
            const ambiguousInput = document.getElementById('gen-ambiguous');

            if (!lengthInput || !uppercaseInput || !numbersInput || !symbolsInput || !ambiguousInput) {
                showToast('Password generator controls not found', 'error');
                return;
            }

            const length = lengthInput.value;
            const uppercase = uppercaseInput.checked;
            const numbers = numbersInput.checked;
            const symbols = symbolsInput.checked;
            const excludeAmbiguous = ambiguousInput.checked;

            const params = new URLSearchParams({
                action: 'generate_password',
                length: length,
                uppercase: uppercase,
                numbers: numbers,
                symbols: symbols,
                exclude_ambiguous: excludeAmbiguous
            });

            const response = await fetch(`dashboard.php?${params.toString()}`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const data = await response.json();

            if (data.success && data.password) {
                const passwordField = document.getElementById('generated-password');
                if (passwordField) {
                    passwordField.value = data.password;
                    updatePasswordStrength(data.password);
                    showToast('Password generated successfully', 'success');
                }
            } else {
                showToast(data.message || 'Failed to generate password', 'error');
            }
        } catch (error) {
            console.error('Password generation error:', error);
            showToast('Error generating password: ' + error.message, 'error');
        }
    }

    function updatePasswordStrength(password) {
        if (!password) {
            const indicator = document.getElementById('strength-indicator');
            const text = document.getElementById('strength-text');
            if (indicator) indicator.style.width = '0%';
            if (text) text.textContent = 'No Password';
            return;
        }

        const strength = calculatePasswordStrength(password);
        const indicator = document.getElementById('strength-indicator');
        const text = document.getElementById('strength-text');

        if (indicator) {
            indicator.style.width = strength.percentage + '%';
        }
        if (text) {
            text.textContent = strength.label;
        }
    }

    function calculatePasswordStrength(password) {
        let score = 0;
        
        // Length scoring
        if (password.length >= 8) score += 15;
        if (password.length >= 12) score += 15;
        if (password.length >= 16) score += 10;
        
        // Character type scoring
        if (/[a-z]/.test(password)) score += 15;
        if (/[A-Z]/.test(password)) score += 15;
        if (/[0-9]/.test(password)) score += 15;
        if (/[^a-zA-Z0-9]/.test(password)) score += 15;

        // Variety bonus
        const charTypes = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^a-zA-Z0-9]/].filter(p => p.test(password)).length;
        if (charTypes >= 4) score += 10;
        if (charTypes >= 3) score += 5;

        let label = 'Very Weak';
        if (score >= 95) label = 'Very Strong';
        else if (score >= 80) label = 'Strong';
        else if (score >= 60) label = 'Good';
        else if (score >= 40) label = 'Medium';
        else if (score >= 20) label = 'Weak';

        return { percentage: Math.min(score, 100), label };
    }

    async function copyGeneratedPassword() {
        try {
            const passwordField = document.getElementById('generated-password');
            if (!passwordField || !passwordField.value) {
                showToast('No password to copy. Generate one first.', 'warning');
                return;
            }

            const password = passwordField.value;

            try {
                await navigator.clipboard.writeText(password);
                showToast('Password copied to clipboard ✓', 'success');
                
                // Visual feedback
                const copyBtn = document.getElementById('copy-password-btn');
                if (copyBtn) {
                    const originalIcon = copyBtn.innerHTML;
                    copyBtn.innerHTML = '<i class="fas fa-check"></i><span>Copied!</span>';
                    copyBtn.style.pointerEvents = 'none';
                    
                    setTimeout(() => {
                        copyBtn.innerHTML = originalIcon;
                        copyBtn.style.pointerEvents = 'auto';
                    }, 2000);
                }
            } catch (clipboardErr) {
                // Fallback for browsers without clipboard API
                const textarea = document.createElement('textarea');
                textarea.value = password;
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                showToast('Password copied to clipboard (fallback method)', 'success');
            }
        } catch (error) {
            console.error('Copy error:', error);
            showToast('Failed to copy password: ' + error.message, 'error');
        }
    }

    async function exportAsJSON() {
    const response = await fetch('dashboard.php?action=export&type=json', { credentials: 'same-origin' });
        const data = await response.json();

        if (data.success) {
            downloadFile(data.data, 'credentials.json', 'application/json');
            showToast('Credentials exported as JSON', 'success');
        }
    }

    async function exportAsCSV() {
    const response = await fetch('dashboard.php?action=export&type=csv', { credentials: 'same-origin' });
        const data = await response.json();

        if (data.success) {
            downloadFile(data.data, 'credentials.csv', 'text/csv');
            showToast('Credentials exported as CSV', 'success');
        }
    }

    function downloadFile(data, filename, mimeType) {
        const blob = new Blob([data], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    async function clearAllData() {
        if (confirm('Are you sure you want to clear all data? This action cannot be undone.')) {
            const response = await fetch('dashboard.php?action=clear_data', { method: 'POST', credentials: 'same-origin' });
            const data = await response.json();

            if (data.success) {
                setCredentialData({});
                renderCredentials('credentials');
                renderFavorites();
                renderGroups();
                updateStats();
                showToast('All data cleared', 'success');
            }
        }
    }

    // showPerformanceMetrics removed — performance endpoint hidden from public UI

    async function logout() {
        try {
            const response = await fetch('logout.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=logout&transport=fetch'
            });

            const data = await response.json();

            if (data && data.success) {
                stopStatsPolling();
                window.location.href = 'login.html';
                return;
            }

            console.warn('Logout response did not indicate success, falling back to hard redirect.', data);
        } catch (error) {
            console.error('Logout failed, falling back to hard redirect.', error);
        }

        stopStatsPolling();
        window.location.href = 'logout.php';
    }

    // Clear polling when the page unloads to avoid dangling timers
    window.addEventListener('beforeunload', () => {
        stopStatsPolling();
    });

    // Global functions for inline event handlers
    // Utility to unescape HTML-escaped attribute values
    function unescapeHtml(str) {
        if (!str) return '';
        const txt = document.createElement('textarea');
        txt.innerHTML = str;
        return txt.value;
    }

    // Event delegation for credential actions (edit / copy / delete / toggle-favorite)
    const credentialsContainer = document.getElementById('credentials-list');
    if (recentContainer) {
        recentContainer.addEventListener('click', handleRecentAction);
    }

    window.filterByGroup = function(group) {
        switchSection('credentials');
        // Implement group filtering
        showToast(`Filtering by group: ${group}`, 'info');
    };

    async function handleCredentialFavoriteToggle(service) {
        try {
            const response = await fetch('dashboard.php?action=toggle_favorite', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ service })
            });
            const data = await response.json();
            if (data.success) {
                const updated = data.credential || (credentials[service] ? { ...credentials[service], favorite: !credentials[service].favorite } : null);
                if (updated) {
                    upsertCredential(updated);
                }
                renderCredentials('credentials');
                renderFavorites();
                renderGroups();
                await loadRecent();
                await updateStats();
                showToast('Favorite updated', 'success');
            } else {
                showToast(data.message || 'Failed to update favorite', 'error');
            }
        } catch (err) {
            console.error('Toggle favorite error', err);
            showToast('Failed to update favorite', 'error');
        }
    }

    if (credentialsContainer) {
        credentialsContainer.addEventListener('click', async (e) => {
            const btn = e.target.closest('.action-btn');
            if (!btn) return;
            const action = btn.getAttribute('data-action');
            // Data attributes may have been HTML-escaped when rendering; normalize using unescapeHtml
            const service = unescapeHtml(btn.getAttribute('data-service'));
            // debug helper: log action/service to help diagnose broken handlers
            // console.debug('credentials action:', action, 'service:', service);
            if (!action || !service) return;

            if (action === 'edit') {
                const credential = credentials[service];
                if (credential) {
                    openCredentialModal({ service, ...credential });
                    // record access (update lastAccessed/accessCount)
                    recordAccess(service);
                }
                return;
            }

            if (action === 'copy') {
                const credential = credentials[service];
                if (credential && credential.password) {
                    try {
                        await navigator.clipboard.writeText(credential.password);
                        showToast('Password copied to clipboard', 'success');
                        // record access
                        await recordAccess(service);
                    } catch (err) {
                        showToast('Failed to copy password', 'error');
                    }
                }
                return;
            }

            if (action === 'delete') {
                if (!confirm(`Are you sure you want to delete the credential for "${service}"?`)) return;
                try {
                    const response = await fetch('dashboard.php?action=delete_credential', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ service })
                    });
                    const data = await response.json();
                    if (data.success) {
                        // Store deleted credential in recovery bin (max 50 items via Stack)
                        const deletedItem = {
                            service: service,
                            credential: credentials[service],
                            deletedAt: new Date().toISOString(),
                            timestamp: Date.now()
                        };
                        deletedCredentials.push(deletedItem);
                        if (deletedCredentials.length > 50) {
                            deletedCredentials.shift();  // Remove oldest if exceeds 50
                        }
                        updateRecoveryBadge();
                        
                        removeCredential(service);
                        renderCredentials('credentials');
                        renderFavorites();
                        renderGroups();
                        await loadRecent();
                        await updateStats();
                        showToast('Credential deleted. Click the bin icon to recover.', 'success');
                    } else {
                        showToast(data.message || 'Failed to delete credential', 'error');
                    }
                } catch (err) {
                    console.error('Delete credential error', err);
                    showToast('Failed to delete credential', 'error');
                }
                return;
            }

            if (action === 'toggle-favorite') {
                await handleCredentialFavoriteToggle(service);
            }
        });
    }

    // Utility functions
    function showLoading() {
        loadingOverlay.classList.add('show');
    }

    function hideLoading() {
        loadingOverlay.classList.remove('show');
    }

    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
            <div class="toast-content">
                <div class="toast-title">${type.charAt(0).toUpperCase() + type.slice(1)}</div>
                <div class="toast-message">${message}</div>
            </div>
            <button class="toast-close">&times;</button>
        `;

        const container = document.getElementById('toast-container');
        container.appendChild(toast);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.remove();
            }
        }, 5000);

        // Close button
        toast.querySelector('.toast-close').addEventListener('click', () => {
            toast.remove();
        });
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + N for new credential
        if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
            e.preventDefault();
            openCredentialModal();
        }

        // Ctrl/Cmd + F for search
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            document.getElementById('credential-search').focus();
        }

        // Escape to close modals
        if (e.key === 'Escape') {
            closeModal();
        }
    });

    // Recovery Bin Functions (Stack-based)
    function updateRecoveryBadge() {
        if (deletedCredentials.length > 0) {
            recoveryCountBadge.textContent = deletedCredentials.length;
            recoveryCountBadge.classList.remove('hidden');
        } else {
            recoveryCountBadge.classList.add('hidden');
        }
    }

    function openRecoveryBin() {
        if (!recoveryModal) return;
        renderRecoveryItems();
        recoveryModal.classList.add('show');
        document.body.classList.add('modal-open');
    }

    function closeRecoveryBin() {
        if (!recoveryModal) return;
        recoveryModal.classList.remove('show');
        document.body.classList.remove('modal-open');
    }

    function renderRecoveryItems() {
        const container = document.getElementById('recovery-list');
        if (!container) return;
        
        container.innerHTML = '';

        if (deletedCredentials.length === 0) {
            container.innerHTML = `
                <div class="recovery-empty">
                    <i class="fas fa-trash"></i>
                    <p>No deleted credentials in recovery bin</p>
                </div>
            `;
            return;
        }

        // Display in reverse order (most recent first) - LIFO (Stack)
        [...deletedCredentials].reverse().forEach((item, index) => {
            const timeAgo = getTimeAgo(item.timestamp);
            const recoveryHtml = `
                <div class="recovery-item">
                    <div class="recovery-item-info">
                        <div class="recovery-item-service">${escapeHtml(item.service)}</div>
                        <div class="recovery-item-meta">
                            <span><i class="fas fa-user"></i> ${escapeHtml(item.credential.username || 'N/A')}</span>
                            <span><i class="fas fa-clock"></i> ${timeAgo}</span>
                        </div>
                    </div>
                    <div class="recovery-item-actions">
                        <button class="btn-restore" onclick="restoreCredential('${escapeHtml(item.service)}', ${index})" title="Restore this credential">
                            <i class="fas fa-undo"></i> Restore
                        </button>
                        <button onclick="removePermanently('${escapeHtml(item.service)}', ${index})" title="Permanently delete">
                            <i class="fas fa-times"></i> Delete
                        </button>
                    </div>
                </div>
            `;
            container.innerHTML += recoveryHtml;
        });
    }

    function getTimeAgo(timestamp) {
        const now = Date.now();
        const diff = now - timestamp;
        const seconds = Math.floor(diff / 1000);
        const minutes = Math.floor(seconds / 60);
        const hours = Math.floor(minutes / 60);
        const days = Math.floor(hours / 24);

        if (seconds < 60) return 'just now';
        if (minutes < 60) return `${minutes}m ago`;
        if (hours < 24) return `${hours}h ago`;
        return `${days}d ago`;
    }

    window.restoreCredential = async function(service, index) {
        try {
            const itemToRestore = [...deletedCredentials].reverse()[index];
            if (!itemToRestore) return;

            // Re-add to credentials
            credentials[service] = itemToRestore.credential;
            credentialList.push(itemToRestore.credential);

            // Remove from recovery bin
            const actualIndex = deletedCredentials.length - 1 - index;
            deletedCredentials.splice(actualIndex, 1);
            updateRecoveryBadge();

            // Persist the restoration
            renderRecoveryItems();
            renderCredentials('credentials');
            renderFavorites();
            renderGroups();
            await loadRecent();
            await updateStats();
            showToast(`Credential "${service}" restored successfully!`, 'success');
        } catch (err) {
            console.error('Restore error', err);
            showToast('Failed to restore credential', 'error');
        }
    };

    window.removePermanently = function(service, index) {
        if (!confirm(`Permanently delete "${service}"? This cannot be undone.`)) return;
        
        const itemToDelete = [...deletedCredentials].reverse()[index];
        if (!itemToDelete) return;

        const actualIndex = deletedCredentials.length - 1 - index;
        deletedCredentials.splice(actualIndex, 1);
        updateRecoveryBadge();
        renderRecoveryItems();
        showToast(`"${service}" permanently deleted`, 'success');
    };

    // Recovery bin button event listeners
    if (recoveryBinBtn) {
        recoveryBinBtn.addEventListener('click', openRecoveryBin);
    }

    if (recoveryModal) {
        // Close button in recovery modal
        const closeBtn = recoveryModal.querySelector('.modal-close-btn');
        if (closeBtn) {
            closeBtn.addEventListener('click', closeRecoveryBin);
        }

        // Close on overlay click
        recoveryModal.addEventListener('click', (e) => {
            if (e.target === recoveryModal) {
                closeRecoveryBin();
            }
        });
    }
});
