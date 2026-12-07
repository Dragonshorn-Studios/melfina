// Interactive Knowledge Graph Viewer - Lightweight Version
// No D3.js dependency - uses vanilla JavaScript

// The link forms whose action carries the `/0` placeholder the viewer
// swaps for the selected link id.
const LINK_FORM_IDS = ['kg-fix-form', 'kg-confirm-form', 'kg-permanent-form', 'kg-unpermanent-form', 'kg-retract-form'];

const KnowledgeGraphSimple = {
    config: {
        width: 800,
        height: 800,
        nodeRadius: 8,
        focusedNodeRadius: 10,
        linkWidth: 1.25,
        focusedLinkWidth: 2.5,
        colors: {
            nodeFill: 'var(--color-panel)',
            nodeStroke: 'var(--color-cream)',
            focusedNode: 'var(--color-amber)',
            focusedNodeStroke: 'var(--color-amber)',
            permanentLink: 'var(--color-amber)',
            disputedLink: 'var(--color-danger)',
            text: 'var(--color-cream)',
            textSecondary: 'var(--color-steel)',
            compass: 'var(--color-amber)',
            grid: 'var(--color-border)',
        },
        font: {
            family: 'IBM Plex Mono, ui-monospace, monospace',
            size: 12,
            label: 11,
        },
    },

    state: {
        nodes: [],
        links: [],
        focusId: null,
        selectedLinkId: null,
        selectedNodeId: null,
        transform: { x: 0, y: 0, k: 1 },
        isDragging: false,
        dragStart: null,
        hoveredNode: null,
        draggingNode: null,
        searchQuery: '',
        savedPositions: {},
        loadingForms: new Set(),
        viewInitialized: false,
        snapshotLoaded: false,
    },

    // Get CSRF token for AJAX requests
    getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    },

    // Read a failed answer, whatever shape it arrives in. A 500 from the
    // web server is an HTML page, not JSON — reporting that as a network
    // error hides the real cause.
    async readError(response) {
        let message = `Request failed (HTTP ${response.status})`;

        try {
            const body = await response.text();

            if (body) {
                try {
                    const parsed = JSON.parse(body);

                    // A refused write carries its copy per field; the
                    // top-level message is only a summary of them.
                    const fields = parsed.errors
                        ? Object.values(parsed.errors).flat().filter(Boolean)
                        : [];

                    message = fields[0] || parsed.message || parsed.error || message;
                } catch {
                    message = `${message} — ${body.slice(0, 200)}`;
                }
            }
        } catch {
            // The body cannot be read; the status is all we have.
        }

        return message;
    },

    // Default headers for AJAX requests
    getAjaxHeaders() {
        return {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken(),
        };
    },

    // JSON body headers — the CSRF token still has to ride along.
    getJsonHeaders() {
        return {
            ...this.getAjaxHeaders(),
            'Content-Type': 'application/json',
        };
    },

    // Query ids and path segments must be digits. `?link=../entries/42`
    // must not become a fetch to `/entries/42`.
    numericId(value) {
        if (value === null || value === undefined) {
            return null;
        }

        const raw = String(value).trim();

        return /^\d+$/.test(raw) ? raw : null;
    },

    linkUrl(linkId, suffix = '') {
        return `/api/v1/knowledge/links/${encodeURIComponent(linkId)}${suffix}`;
    },

    entryUrl(entryId) {
        return `/api/v1/knowledge/entries/${encodeURIComponent(entryId)}`;
    },

    // The one write path: it sends the request, reports a refused write
    // the way every panel does, and hands a successful answer to the
    // caller. `formId` lights the submit button while the request runs.
    async write(url, { method = 'POST', body = null, headers = null, formId = null, failure = 'Request failed.', onSuccess, onError = null }) {
        if (formId) {
            this.setLoading(formId, true);
        }

        try {
            const response = await fetch(url, {
                method,
                headers: headers ?? this.getAjaxHeaders(),
                body,
            });

            if (!response.ok) {
                const error = await this.readError(response);
                this.showStatus(error || failure, 'error');
                return;
            }

            onSuccess(await response.json());
        } catch (error) {
            onError?.(error);
            this.showStatus('Network error. Please try again.', 'error');
        } finally {
            if (formId) {
                this.setLoading(formId, false);
            }
        }
    },

    // The API answers with `from_id`/`to_id`; the viewer works with
    // `from`/`to`. Observations ride along when the snapshot or a write
    // includes them.
    toLink(dataLink) {
        return {
            id: dataLink.id,
            from: dataLink.from_id ?? dataLink.from,
            to: dataLink.to_id ?? dataLink.to,
            predicate: dataLink.predicate,
            confidence: dataLink.confidence,
            permanent: dataLink.permanent,
            disputed: dataLink.disputed,
            observations: Array.isArray(dataLink.observations) ? dataLink.observations : [],
            observation_count: Number.isFinite(Number(dataLink.observation_count))
                ? Number(dataLink.observation_count)
                : (Array.isArray(dataLink.observations) ? dataLink.observations.length : 0),
        };
    },

    updateDimensions() {
        if (!this.elements.svg) {
            return;
        }

        this.config.width = Math.max(320, this.elements.svg.clientWidth || 1200);
        this.config.height = Math.max(320, this.elements.svg.clientHeight || 760);
        this.elements.svg.setAttribute('viewBox', `0 0 ${this.config.width} ${this.config.height}`);
    },

    loadSavedPositions() {
        try {
            const positions = JSON.parse(localStorage.getItem('kg-node-positions') || '{}');
            this.state.savedPositions = positions;
        } catch (e) {
            this.state.savedPositions = {};
        }
    },

    elements: {
        root: null,
        svg: null,
        nodeLayer: null,
        linkLayer: null,
        textLayer: null,
        compassLayer: null,
        gridLayer: null,
    },

    async init(rootElement) {
        this.elements.root = rootElement;
        this.elements.svg = rootElement.querySelector('.kg-svg');
        
        if (!this.elements.svg) {
            console.error('SVG element not found');
            return;
        }
        
        this.updateDimensions();
        
        this.parseInitialData();
        
        this.loadSavedPositions();
        
        if (this.state.nodes.length > 0) {
            this.applyForceLayout();
        }
        
        this.setupSVG();
        
        this.setupEvents();
        
        this.render();
        this.renderEntityList();

        // The Blade snapshot is the same constellation the API would
        // return. Fetching it again on first paint ships every capped
        // observation list twice.
        if (this.state.snapshotLoaded) {
            this.finishInitialView();
        } else {
            await this.loadData(this.state.focusId);
        }

        if (this.state.focusId) {
            this.centerOnNode(this.state.focusId);
        }
    },

    parseInitialData() {
        const dataEl = document.getElementById('kg-data');

        if (!dataEl) {
            return;
        }

        try {
            const snapshot = JSON.parse(dataEl.textContent);
            this.state.nodes = snapshot.nodes || [];
            this.state.links = (snapshot.links || []).map((link) => this.toLink(link));
            this.state.snapshotLoaded = true;
        } catch (error) {
            console.error('Failed to parse initial data:', error);
            this.showStatus('The graph data on this page could not be read.', 'error');
        }
        
        if (this.elements.root) {
            // An empty data-focus is a real no-focus load: keep null so
            // the API is not asked for a constellation around nodes[0],
            // the URL is not rewritten with ?focus=, and the spiral
            // layout stays in effect.
            this.state.focusId = this.numericId(this.elements.root.dataset.focus);
            const linkId = this.numericId(this.elements.root.dataset.link);
            this.state.selectedLinkId = (linkId && this.state.links.some(
                (link) => String(link.id) === linkId,
            )) ? linkId : null;
        }
    },

    async loadData(focusId = null) {
        try {
            const params = new URLSearchParams();
            const focus = this.numericId(focusId);
            if (focus) {
                params.set('focus', focus);
            }
            params.set('hops', '2');
            params.set('limit', '250');
            
            const response = await fetch(`/api/v1/knowledge/graph?${params.toString()}`);
            
            if (response.ok) {
                const data = await response.json();
                this.state.nodes = data.nodes || [];
                this.state.links = (data.links || []).map((link) => this.toLink(link));

                // A missing focus id must stay unfocused — not jump to
                // nodes[0] and rewrite the share URL.
                if (focus && !this.state.nodes.some(n => String(n.id) === String(focus))) {
                    this.state.focusId = null;
                }

                this.applyForceLayout();
                this.updateURL();
                this.render();
                this.renderEntityList();
                this.finishInitialView();
            } else {
                this.showStatus(await this.readError(response), 'error');
            }
        } catch (error) {
            console.error('Failed to load graph data:', error);
            this.showStatus('Could not reach the server. Please try again.', 'error');
        }
    },

    finishInitialView() {
        if (!this.state.viewInitialized) {
            this.fitGraph();
            this.state.viewInitialized = true;
        }

        this.revealSelectedLink();
    },

    revealSelectedLink() {
        if (!this.state.selectedLinkId) {
            return;
        }

        const selectedLink = this.state.links.find(
            (link) => String(link.id) === String(this.state.selectedLinkId),
        );
        if (selectedLink) {
            this.showLink(selectedLink);
        } else {
            this.state.selectedLinkId = null;
        }
    },

    setupSVG() {
        const svg = this.elements.svg;
        
        while (svg.firstChild) {
            svg.removeChild(svg.firstChild);
        }

        const defs = this.createElement('defs');
        for (const [id, color] of [['kg-arrow-steel', '#8A9BB0'], ['kg-arrow-amber', '#E8A838'], ['kg-arrow-danger', '#C45C4A']]) {
            const marker = this.createElement('marker');
            for (const [key, value] of Object.entries({
                id,
                viewBox: '0 0 10 10',
                refX: '9',
                refY: '5',
                markerWidth: '6',
                markerHeight: '6',
                orient: 'auto-start-reverse',
            })) {
                marker.setAttribute(key, value);
            }
            const arrow = this.createElement('path');
            arrow.setAttribute('d', 'M 0 0 L 10 5 L 0 10 z');
            arrow.setAttribute('fill', color);
            marker.appendChild(arrow);
            defs.appendChild(marker);
        }
        svg.appendChild(defs);

        this.elements.gridLayer = this.createElement('g');
        this.elements.compassLayer = this.createElement('g');
        this.elements.linkLayer = this.createElement('g');
        this.elements.nodeLayer = this.createElement('g');
        this.elements.textLayer = this.createElement('g');

        svg.appendChild(this.elements.gridLayer);
        svg.appendChild(this.elements.compassLayer);
        svg.appendChild(this.elements.linkLayer);
        svg.appendChild(this.elements.nodeLayer);
        svg.appendChild(this.elements.textLayer);
    },

    createElement(tag) {
        return document.createElementNS('http://www.w3.org/2000/svg', tag);
    },

    setupEvents() {
        const svg = this.elements.svg;
        
        // Resize handler — the console rail can also change the stage width
        // without resizing the window.
        const resize = () => {
            this.updateDimensions();
            this.render();
        };
        window.addEventListener('resize', resize);
        if ('ResizeObserver' in window) {
            new ResizeObserver(resize).observe(this.elements.root);
        }
        
        // Zoom with mouse wheel
        svg.addEventListener('wheel', (e) => this.handleWheel(e));
        
        // Pan and pinch on the canvas; node dragging keeps the mouse path below.
        this.setupCanvasPointerControls();
        document.addEventListener('mousemove', (e) => this.handlePanMove(e));
        document.addEventListener('mouseup', () => this.handlePanEnd());
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => this.handleKeyDown(e));
        
        // Form handlers
        this.setupFormHandlers();

        this.setupInspectorNav();
        
        // Search
        this.setupSearch();
        
        // Refresh and viewport controls
        const refreshBtn = document.getElementById('kg-refresh');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => this.loadData());
        }
        document.getElementById('kg-zoom-in')?.addEventListener('click', () => this.zoomIn());
        document.getElementById('kg-zoom-out')?.addEventListener('click', () => this.zoomOut());
        document.getElementById('kg-fit')?.addEventListener('click', () => this.fitGraph());
    },

    setupFormHandlers() {
        // The link forms carry a `0` placeholder that the viewer swaps for
        // the selected link id. The pristine template is kept so every
        // selection rewrites the action from scratch.
        LINK_FORM_IDS.forEach((id) => {
            const form = document.getElementById(id);
            if (form) {
                form.dataset.actionTemplate = form.action;
            }
        });

        const submitHandlers = {
            'kg-new-entity-form': (e) => this.handleNewEntitySubmit(e),
            'kg-new-link-form': (e) => this.handleNewLinkSubmit(e),
            'kg-fix-form': (e) => this.handleFixLinkSubmit(e),
            'kg-confirm-form': (e) => this.handleConfirmLinkSubmit(e),
            'kg-permanent-form': (e) => this.handlePermanentLinkSubmit(e, true),
            'kg-unpermanent-form': (e) => this.handlePermanentLinkSubmit(e, false),
            'kg-retract-form': (e) => this.handleRetractLinkSubmit(e),
        };

        for (const [id, handler] of Object.entries(submitHandlers)) {
            const form = document.getElementById(id);
            if (form) {
                form.addEventListener('submit', handler);
            }
        }

        // Node edit button
        const nodeEditBtn = document.getElementById('kg-node-edit');
        if (nodeEditBtn) {
            nodeEditBtn.addEventListener('click', (e) => this.handleNodeEdit(e));
        }
    },

    // Inspector navigation is delegated so neighbor rows rebuilt on
    // every selection still open by stable id, never by displayed name.
    setupInspectorNav() {
        const inspector = document.querySelector('.kg-inspector');
        if (!inspector) {
            return;
        }

        inspector.addEventListener('click', (event) => {
            const control = event.target.closest('[data-kg-nav]');
            if (!control || !inspector.contains(control) || control.disabled) {
                return;
            }

            event.preventDefault();

            const linkId = this.numericId(control.dataset.linkId);
            const entityId = this.numericId(control.dataset.entityId);

            if (linkId) {
                this.openLinkById(linkId);
            } else if (entityId) {
                this.openEntityById(entityId);
            }
        });
    },

    openEntityById(id) {
        const nodeId = this.numericId(id);
        if (!nodeId) {
            return;
        }

        const node = this.state.nodes.find((candidate) => String(candidate.id) === nodeId);
        if (node) {
            this.selectNode(node);
            return;
        }

        this.focusNode(nodeId);
    },

    openLinkById(id) {
        const linkId = this.numericId(id);
        if (!linkId) {
            return;
        }

        const link = this.state.links.find((candidate) => String(candidate.id) === linkId);
        if (link) {
            this.selectLink(link);
        }
    },

    setupSearch() {
        const searchInput = document.getElementById('kg-search');
        if (!searchInput) return;

        let timeout = null;
        
        searchInput.addEventListener('input', async (e) => {
            clearTimeout(timeout);
            this.state.searchQuery = e.target.value.trim().toLowerCase();
            this.syncEntityRows();
            this.render();
            
            if (this.state.searchQuery.length < 2) {
                this.updateSearchResults([]);
                return;
            }

            timeout = setTimeout(async () => {
                try {
                    const response = await fetch(`/api/v1/knowledge/entries?q=${encodeURIComponent(this.state.searchQuery)}&limit=10`);
                    if (response.ok) {
                        const data = await response.json();
                        this.updateSearchResults(data.results || []);
                    } else {
                        this.showStatus(await this.readError(response), 'error');
                    }
                } catch (error) {
                    console.error('Search failed:', error);
                    this.showStatus('Could not reach the server. Please try again.', 'error');
                }
            }, 300);
        });

        searchInput.addEventListener('blur', () => {
            setTimeout(() => this.updateSearchResults([]), 200);
        });

        // Picking a name from the results focuses that entity.
        searchInput.addEventListener('change', (e) => {
            const option = [...searchInput.list?.options ?? []]
                .find((candidate) => candidate.value === e.target.value);

            if (option?.dataset.id) {
                this.focusNode(option.dataset.id);
                e.target.value = '';
                this.state.searchQuery = '';
                this.syncEntityRows();
                this.render();
            }
        });

        searchInput.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') {
                return;
            }
            e.preventDefault();
            const first = [...document.querySelectorAll('.kg-entity-row')].find((row) => !row.hidden);
            if (first) {
                this.selectNodeById(first.dataset.entityId);
            }
        });
    },

    matchesQuery(node) {
        if (!this.state.searchQuery) {
            return true;
        }
        return `${node.name} ${node.type} ${node.summary ?? ''}`.toLowerCase().includes(this.state.searchQuery);
    },

    renderEntityList() {
        const list = document.getElementById('kg-entity-list');
        if (!list) return;

        list.innerHTML = '';
        for (const node of this.state.nodes) {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'kg-entity-row';
            row.dataset.entityId = String(node.id);
            row.dataset.search = `${node.name} ${node.type} ${node.summary ?? ''}`.toLowerCase();
            row.addEventListener('click', () => this.selectNodeById(node.id));

            const name = document.createElement('span');
            name.className = 'kg-entity-row__name';
            name.textContent = node.name;
            const meta = document.createElement('span');
            meta.className = 'kg-entity-row__meta';
            meta.textContent = node.type;
            row.append(name, meta);
            list.appendChild(row);
        }
        this.syncEntityRows();
    },

    syncEntityRows() {
        const rows = [...document.querySelectorAll('.kg-entity-row')];
        let visible = 0;
        for (const row of rows) {
            const matches = !this.state.searchQuery || row.dataset.search.includes(this.state.searchQuery);
            row.hidden = !matches;
            row.classList.toggle('is-active', row.dataset.entityId === this.state.selectedNodeId);
            if (matches) visible += 1;
        }
        const noun = rows.length === 1 ? 'entity' : 'entities';
        const text = this.state.searchQuery ? `${visible} of ${rows.length} ${noun}` : `${rows.length} ${noun}`;
        const searchCount = document.getElementById('kg-search-count');
        const entityCount = document.getElementById('kg-entity-count');
        if (searchCount) searchCount.textContent = text;
        if (entityCount) entityCount.textContent = text;
    },

    selectNodeById(nodeId) {
        const node = this.state.nodes.find((candidate) => String(candidate.id) === String(nodeId));
        if (node) {
            this.selectNode(node);
        }
    },

    updateSearchResults(results) {
        const resultsEl = document.getElementById('kg-search-results');
        if (!resultsEl) return;

        resultsEl.innerHTML = '';
        
        if (results.length === 0) {
            resultsEl.classList.add('hidden');
            return;
        }

        results.forEach(r => {
            const option = document.createElement('option');
            option.value = r.name;
            option.dataset.id = r.id;
            resultsEl.appendChild(option);
        });
        
        resultsEl.classList.remove('hidden');
    },

    svgPoint(event) {
        const svg = this.elements.svg;
        const ctm = svg.getScreenCTM();
        if (!ctm) {
            return { x: 0, y: 0 };
        }
        const point = svg.createSVGPoint();
        point.x = event.clientX;
        point.y = event.clientY;
        return point.matrixTransform(ctm.inverse());
    },

    setupCanvasPointerControls() {
        const svg = this.elements.svg;
        const root = this.elements.root;
        const pointers = new Map();
        let panning = false;
        let moved = false;
        let panStart = null;
        let startX = 0;
        let startY = 0;
        let pinch = null;

        const interactiveTarget = (target) => target.closest('.kg-node, .kg-node-label, .kg-edge-hit, .kg-edge-label');
        const distance = (a, b) => Math.max(1, Math.hypot(a.x - b.x, a.y - b.y));
        const midpoint = (a, b) => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 });
        const pair = () => [...pointers.values()].slice(0, 2);
        const beginPan = (point) => {
            panning = true;
            panStart = point;
            startX = this.state.transform.x;
            startY = this.state.transform.y;
            root.classList.add('is-panning');
        };
        const beginPinch = () => {
            const [a, b] = pair();
            if (!a || !b) return;
            const center = midpoint(a, b);
            pinch = {
                startDistance: distance(a, b),
                startScale: this.state.transform.k,
                worldX: (center.x - this.state.transform.x) / this.state.transform.k,
                worldY: (center.y - this.state.transform.y) / this.state.transform.k,
            };
            panning = false;
            moved = true;
            root.classList.remove('is-panning');
        };

        svg.addEventListener('pointerdown', (event) => {
            if (event.button !== 0 || interactiveTarget(event.target)) {
                return;
            }
            const point = this.svgPoint(event);
            pointers.set(event.pointerId, point);
            svg.setPointerCapture(event.pointerId);
            if (pointers.size === 1) {
                moved = false;
                beginPan(point);
            } else if (pointers.size === 2) {
                beginPinch();
            }
        });

        svg.addEventListener('pointermove', (event) => {
            if (pointers.has(event.pointerId)) {
                pointers.set(event.pointerId, this.svgPoint(event));
            }
            if (pinch && pointers.size >= 2) {
                const [a, b] = pair();
                if (!a || !b) return;
                const center = midpoint(a, b);
                this.state.transform.k = this.clamp(
                    pinch.startScale * (distance(a, b) / pinch.startDistance),
                    0.05,
                    2.6,
                );
                this.state.transform.x = center.x - pinch.worldX * this.state.transform.k;
                this.state.transform.y = center.y - pinch.worldY * this.state.transform.k;
                this.applyTransform();
                return;
            }
            if (!panning || !panStart) {
                return;
            }
            const point = this.svgPoint(event);
            const dx = point.x - panStart.x;
            const dy = point.y - panStart.y;
            if (Math.abs(dx) + Math.abs(dy) > 3) {
                moved = true;
            }
            this.state.transform.x = startX + dx;
            this.state.transform.y = startY + dy;
            this.applyTransform();
        });

        const endPointer = (event, cancelled = false) => {
            const hadPinch = !!pinch;
            const wasPanning = panning;
            pointers.delete(event.pointerId);
            if (svg.hasPointerCapture(event.pointerId)) {
                svg.releasePointerCapture(event.pointerId);
            }
            if (pinch && pointers.size < 2) {
                pinch = null;
            }
            if (pointers.size === 1) {
                beginPan([...pointers.values()][0]);
                moved = true;
                return;
            }
            if (pointers.size > 1) {
                beginPinch();
                return;
            }
            panning = false;
            root.classList.remove('is-panning');
            if (!cancelled && wasPanning && !moved && !hadPinch && !interactiveTarget(event.target)) {
                this.clearSelection();
            }
        };

        svg.addEventListener('pointerup', (event) => endPointer(event));
        svg.addEventListener('pointercancel', (event) => endPointer(event, true));
    },

    handleWheel(e) {
        e.preventDefault();

        const svg = this.elements.svg;
        const ctm = svg.getScreenCTM();
        if (!ctm) {
            return;
        }
        const point = svg.createSVGPoint();
        point.x = e.clientX;
        point.y = e.clientY;
        this.zoomAt(e.deltaY < 0 ? 1.16 : 1 / 1.16, point.matrixTransform(ctm.inverse()));
    },

    handlePanMove(e) {
        if (!this.state.isDragging && !this.state.draggingNode) return;
        
        if (this.state.isDragging && this.state.dragStart) {
            // Pan drag
            const dx = e.clientX - this.state.dragStart.x;
            const dy = e.clientY - this.state.dragStart.y;
            
            this.state.transform.x += dx / this.state.transform.k;
            this.state.transform.y += dy / this.state.transform.k;
            
            this.state.dragStart = { x: e.clientX, y: e.clientY };
            this.applyTransform();
            e.preventDefault();
        } else if (this.state.draggingNode && this.state.dragStart) {
            // Node drag
            const node = this.state.draggingNode;
            const dx = (e.clientX - this.state.dragStart.x) / this.state.transform.k;
            const dy = (e.clientY - this.state.dragStart.y) / this.state.transform.k;
            
            node.x = this.state.dragStart.nodeX + dx;
            node.y = this.state.dragStart.nodeY + dy;
            
            this.renderNodes();
            this.renderTextLabels();
            this.renderLinks();
            e.preventDefault();
        }
    },

    handlePanEnd() {
        if (this.state.isDragging) {
            this.state.isDragging = false;
        }
        if (this.state.draggingNode && this.state.dragStart) {
            // Save node position
            this.saveNodePosition(this.state.draggingNode);
            this.state.draggingNode = null;
        }
        this.state.dragStart = null;
    },

    applyTransform() {
        const transform = `translate(${this.state.transform.x}, ${this.state.transform.y}) scale(${this.state.transform.k})`;
        this.elements.linkLayer.setAttribute('transform', transform);
        this.elements.nodeLayer.setAttribute('transform', transform);
        this.elements.textLayer.setAttribute('transform', transform);
        this.elements.root.classList.toggle('kg-is-zoomed-out', this.state.transform.k < 0.56);
    },

    clamp(value, min, max) {
        return Math.max(min, Math.min(max, value));
    },

    graphBounds() {
        const points = this.state.nodes.filter((node) => Number.isFinite(node.x) && Number.isFinite(node.y));
        if (points.length === 0) {
            return { minX: -100, minY: -100, maxX: 100, maxY: 100 };
        }

        return points.reduce((bounds, node) => ({
            minX: Math.min(bounds.minX, node.x),
            minY: Math.min(bounds.minY, node.y),
            maxX: Math.max(bounds.maxX, node.x),
            maxY: Math.max(bounds.maxY, node.y),
        }), { minX: Infinity, minY: Infinity, maxX: -Infinity, maxY: -Infinity });
    },

    fitGraph() {
        const bounds = this.graphBounds();
        const pad = 110;
        const width = Math.max(1, bounds.maxX - bounds.minX + pad * 2);
        const height = Math.max(1, bounds.maxY - bounds.minY + pad * 2);
        const scale = this.clamp(Math.min(this.config.width / width, this.config.height / height), 0.05, 1.25);
        const cx = (bounds.minX + bounds.maxX) / 2;
        const cy = (bounds.minY + bounds.maxY) / 2;

        this.state.transform.k = scale;
        this.state.transform.x = this.config.width / 2 - cx * scale;
        this.state.transform.y = this.config.height / 2 - cy * scale;
        this.applyTransform();
    },

    zoomAt(factor, point = null) {
        const anchor = point ?? { x: this.config.width / 2, y: this.config.height / 2 };
        const worldX = (anchor.x - this.state.transform.x) / this.state.transform.k;
        const worldY = (anchor.y - this.state.transform.y) / this.state.transform.k;

        this.state.transform.k = this.clamp(this.state.transform.k * factor, 0.05, 2.6);
        this.state.transform.x = anchor.x - worldX * this.state.transform.k;
        this.state.transform.y = anchor.y - worldY * this.state.transform.k;
        this.applyTransform();
    },

    centerOnNode(nodeId) {
        const node = this.state.nodes.find((candidate) => String(candidate.id) === String(nodeId));
        if (!node || !Number.isFinite(node.x) || !Number.isFinite(node.y)) {
            return;
        }

        this.state.transform.k = Math.max(this.state.transform.k, 0.92);
        this.state.transform.x = this.config.width / 2 - node.x * this.state.transform.k;
        this.state.transform.y = this.config.height / 2 - node.y * this.state.transform.k;
        this.applyTransform();
    },

    handleKeyDown(event) {
        // Ignore if typing in a field — Delete/Backspace is a destructive
        // shortcut and must not fire from inside the inspector forms.
        const tag = event.target.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target.isContentEditable) {
            return;
        }

        switch (event.key) {
            case 'Escape':
                this.clearSelection();
                break;
            case 'Delete':
            case 'Backspace':
                this.handleDelete();
                break;
            case '+':
            case '=':
                this.zoomIn();
                break;
            case '-':
            case '_':
                this.zoomOut();
                break;
            case '0':
                this.resetZoom();
                break;
            case 'f':
            case 'F':
                this.focusSelected();
                break;
        }
    },

    zoomIn() {
        this.zoomAt(1.2);
    },

    zoomOut() {
        this.zoomAt(1 / 1.2);
    },

    resetZoom() {
        this.fitGraph();
    },

    focusSelected() {
        if (this.state.selectedNodeId) {
            this.focusNode(this.state.selectedNodeId);
        }
    },

    focusNode(nodeId) {
        const node = this.state.nodes.find(n => String(n.id) === String(nodeId));

        this.state.focusId = String(nodeId);
        this.state.selectedNodeId = node ? String(nodeId) : null;
        this.state.selectedLinkId = null;

        this.updateURL();

        if (node) {
            this.selectNode(node);
            return;
        }

        // Reload data focused on an id the canvas has not seen. Only the
        // reload gives freshly created or off-snapshot entities laid-out
        // coordinates; selecting earlier would use stale or missing x/y
        // values and poison the view transform with NaN.
        this.loadData(nodeId).then(() => {
            const laid = this.state.nodes.find(n => String(n.id) === String(nodeId));
            if (!laid || !Number.isFinite(laid.x) || !Number.isFinite(laid.y)) {
                return;
            }

            this.selectNode(laid);
        });
    },

    // URL management
    updateURL() {
        const url = new URL(window.location.href);
        
        if (this.numericId(this.state.focusId)) {
            url.searchParams.set('focus', this.state.focusId);
        } else {
            url.searchParams.delete('focus');
        }
        
        if (this.numericId(this.state.selectedLinkId)) {
            url.searchParams.set('link', this.state.selectedLinkId);
        } else {
            url.searchParams.delete('link');
        }
        
        history.replaceState({}, '', url);
    },

    clearSelection() {
        this.state.selectedNodeId = null;
        this.state.selectedLinkId = null;
        this.state.hoveredNode = null;

        this.updateURL();
        this.render();
        this.showEmpty();
        this.syncEntityRows();
    },

    selectNode(node) {
        this.state.selectedNodeId = String(node.id);
        this.state.selectedLinkId = null;
        this.state.focusId = String(node.id);
        
        this.updateURL();
        this.showNode(node);
        this.render();
        this.syncEntityRows();
        this.centerOnNode(node.id);
    },

    selectLink(link) {
        this.state.selectedLinkId = this.numericId(link.id);
        this.state.selectedNodeId = null;
        
        this.updateURL();
        this.showLink(link);
        this.render();
        this.syncEntityRows();
    },

    // The inspector holds three panels; exactly one of them is visible.
    showInspectorPanel(panel) {
        const panels = {
            empty: 'kg-inspect-empty',
            node: 'kg-inspect-node',
            link: 'kg-inspect-link',
        };

        for (const [name, id] of Object.entries(panels)) {
            const el = document.getElementById(id);
            if (el) el.classList.toggle('hidden', name !== panel);
        }
    },

    showEmpty() {
        this.showInspectorPanel('empty');
    },

    showNode(node) {
        this.showInspectorPanel('node');

        const nodeEl = document.getElementById('kg-inspect-node');
        if (nodeEl) {
            const nameEl = nodeEl.querySelector('#kg-node-name');
            const metaEl = nodeEl.querySelector('#kg-node-meta');
            const summaryEl = nodeEl.querySelector('#kg-node-summary');
            const editEl = nodeEl.querySelector('#kg-node-edit');
            const newFromEl = document.getElementById('kg-new-from');

            if (nameEl) nameEl.textContent = node.name;
            if (metaEl) metaEl.textContent = node.type;
            if (summaryEl) summaryEl.textContent = node.summary || '';
            if (editEl) {
                const nodeId = this.numericId(node.id);
                editEl.href = nodeId
                    ? `/console/knowledge/${encodeURIComponent(nodeId)}/edit`
                    : '#';
            }
            if (newFromEl) newFromEl.value = node.name;

            const related = this.state.links.filter((link) => String(link.from) === String(node.id) || String(link.to) === String(node.id));
            const degreeEl = nodeEl.querySelector('#kg-node-degree');
            const neighborsEl = nodeEl.querySelector('#kg-node-neighbors');
            if (degreeEl) {
                degreeEl.textContent = `${related.length} LINK${related.length === 1 ? '' : 'S'}`;
            }
            if (neighborsEl) {
                neighborsEl.replaceChildren();
                for (const link of related) {
                    neighborsEl.appendChild(this.renderNeighborRow(node, link));
                }
            }
        }
    },

    renderNeighborRow(node, link) {
        const outgoing = String(link.from) === String(node.id);
        const other = this.state.nodes.find(
            (candidate) => String(candidate.id) === String(outgoing ? link.to : link.from),
        );
        const item = document.createElement('li');
        item.className = 'kg-neighbor';

        const line = document.createElement('div');
        line.className = 'kg-neighbor__line';

        const path = document.createElement('span');
        path.className = 'kg-neighbor__path';
        path.textContent = outgoing
            ? `→ ${link.predicate} →`
            : `← ${link.predicate} ←`;

        const peerBtn = document.createElement('button');
        peerBtn.type = 'button';
        peerBtn.className = 'kg-ref';
        peerBtn.dataset.kgNav = 'entity';
        const peerId = this.numericId(outgoing ? link.to : link.from);
        if (peerId) {
            peerBtn.dataset.entityId = peerId;
        } else {
            peerBtn.disabled = true;
        }
        const peerName = other?.name ?? 'missing entity';
        peerBtn.textContent = peerName;
        peerBtn.title = peerName;
        peerBtn.setAttribute('aria-label', `Open entity ${peerName}`);

        line.append(path, peerBtn);

        const edgeBtn = document.createElement('button');
        edgeBtn.type = 'button';
        edgeBtn.className = 'kg-neighbor__edge';
        edgeBtn.dataset.kgNav = 'link';
        const linkId = this.numericId(link.id);
        if (linkId) {
            edgeBtn.dataset.linkId = linkId;
        } else {
            edgeBtn.disabled = true;
        }
        edgeBtn.textContent = '↗';
        edgeBtn.title = `Open ${link.predicate} relationship`;
        edgeBtn.setAttribute('aria-label', `Open ${link.predicate} relationship`);

        item.append(line, edgeBtn);

        return item;
    },

    showLink(link) {
        this.showInspectorPanel('link');

        const linkEl = document.getElementById('kg-inspect-link');

        if (linkEl) {
            const fromNode = this.state.nodes.find(n => String(n.id) === String(link.from));
            const toNode = this.state.nodes.find(n => String(n.id) === String(link.to));

            const labelEl = linkEl.querySelector('#kg-link-label');
            const metaEl = linkEl.querySelector('#kg-link-meta');
            const fixFromEl = linkEl.querySelector('#kg-fix-from');
            const fixToEl = linkEl.querySelector('#kg-fix-to');
            const fixPredicateEl = linkEl.querySelector('#kg-fix-predicate');

            this.bindEndpointButton(
                document.getElementById('kg-link-from'),
                link.from,
                fromNode?.name ?? '?',
            );
            this.bindEndpointButton(
                document.getElementById('kg-link-to'),
                link.to,
                toNode?.name ?? '?',
            );

            if (labelEl) {
                labelEl.textContent = `→ ${link.predicate} →`;
            }

            if (metaEl) {
                const bits = [`confidence ${link.confidence}`];
                if (link.permanent) bits.push('permanent');
                if (link.disputed) bits.push('disputed');
                metaEl.textContent = bits.join(' · ');
            }

            this.renderObservations(link);

            if (fixFromEl) fixFromEl.value = fromNode?.name ?? '';
            if (fixToEl) fixToEl.value = toNode?.name ?? '';
            if (fixPredicateEl) fixPredicateEl.value = link.predicate;

            // The link forms carry a `/0` placeholder that the viewer
            // swaps for the selected link id.
            for (const id of LINK_FORM_IDS) {
                const form = document.getElementById(id);
                if (form) {
                    const template = form.dataset.actionTemplate || form.action;
                    const linkId = this.numericId(link.id);
                    if (linkId) {
                        form.action = template.replace(/\/0(\/|$)/, `/${encodeURIComponent(linkId)}$1`);
                    }
                }
            }

            const permanentForm = document.getElementById('kg-permanent-form');
            const unpermanentForm = document.getElementById('kg-unpermanent-form');

            if (permanentForm) permanentForm.classList.toggle('hidden', !!link.permanent);
            if (unpermanentForm) unpermanentForm.classList.toggle('hidden', !link.permanent);
        }

        // Update new link form
        const newFromEl = document.getElementById('kg-new-from');
        if (newFromEl) {
            const fromNode = this.state.nodes.find(n => String(n.id) === String(link.from));
            newFromEl.value = fromNode?.name ?? '';
        }
    },

    bindEndpointButton(button, entityId, name) {
        if (!button) {
            return;
        }

        button.textContent = name;
        button.title = name;
        button.setAttribute('aria-label', `Open entity ${name}`);

        const id = this.numericId(entityId);
        if (id) {
            button.dataset.entityId = id;
            button.disabled = false;
        } else {
            delete button.dataset.entityId;
            button.disabled = true;
        }
    },

    renderObservations(link) {
        const list = document.getElementById('kg-link-observations');
        const empty = document.getElementById('kg-link-evidence-empty');
        const latestEl = document.getElementById('kg-link-latest');
        const latestHead = document.getElementById('kg-link-latest-head');
        const latestNote = document.getElementById('kg-link-latest-note');
        const history = document.getElementById('kg-link-history');
        const historySummary = document.getElementById('kg-link-history-summary');
        const observations = Array.isArray(link.observations) ? link.observations : [];
        const latest = observations[0] ?? null;
        const shown = observations.length;
        const total = Number.isFinite(Number(link.observation_count))
            ? Number(link.observation_count)
            : shown;

        this.renderMetadata(latest?.data);

        if (empty) {
            empty.classList.toggle('hidden', observations.length > 0);
        }
        if (latestEl) {
            latestEl.classList.toggle('hidden', !latest);
        }
        if (history) {
            history.classList.toggle('hidden', observations.length === 0);
            history.open = false;
        }
        if (historySummary) {
            historySummary.textContent = total > shown
                ? `View history · ${shown} of ${total}`
                : 'View history';
        }

        if (latest && latestHead) {
            latestHead.textContent = [latest.author, this.formatObservationDate(latest.occurred_at || latest.created_at)]
                .filter(Boolean)
                .join(' · ');
        }
        if (latestNote) {
            latestNote.textContent = latest?.note || '';
            latestNote.hidden = !latest?.note;
        }

        if (list) {
            list.replaceChildren();
            for (const observation of observations) {
                list.appendChild(this.renderObservation(observation));
            }
        }
    },

    renderMetadata(data) {
        const section = document.getElementById('kg-link-metadata');
        const list = document.getElementById('kg-link-metadata-list');
        const nested = document.getElementById('kg-link-metadata-nested');
        if (!section || !list) {
            return;
        }

        list.replaceChildren();
        nested?.replaceChildren();

        const scalars = [];
        const complex = [];
        if (data && typeof data === 'object' && !Array.isArray(data)) {
            for (const [key, value] of Object.entries(data)) {
                if (value !== null && typeof value === 'object') {
                    complex.push([key, value]);
                } else if (value !== null && value !== '') {
                    scalars.push([key, value]);
                }
            }
        } else if (Array.isArray(data) && data.length > 0) {
            complex.push(['data', data]);
        }

        for (const [key, value] of scalars) {
            const dt = document.createElement('dt');
            dt.textContent = key;
            const dd = document.createElement('dd');
            dd.textContent = String(value);
            list.append(dt, dd);
        }
        for (const [key, value] of complex) {
            nested?.appendChild(this.renderJsonBlock(key, value));
        }

        section.classList.toggle('hidden', scalars.length === 0 && complex.length === 0);
    },

    formatObservationDate(value) {
        if (!value) {
            return '';
        }

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    },

    renderObservation(observation) {
        const item = document.createElement('li');
        item.className = 'kg-observation';

        const head = document.createElement('p');
        head.className = 'kg-observation__head';
        head.textContent = [observation.author, this.formatObservationDate(observation.occurred_at || observation.created_at)]
            .filter(Boolean)
            .join(' · ');
        item.appendChild(head);

        const dl = document.createElement('dl');
        dl.className = 'kg-observation__meta';
        for (const [label, value] of [
            ['source', observation.source],
            ['note', observation.note],
            ['event', observation.event],
        ]) {
            if (typeof value === 'string' && value !== '') {
                const dt = document.createElement('dt');
                dt.textContent = label;
                const dd = document.createElement('dd');
                dd.textContent = value;
                dl.append(dt, dd);
            }
        }
        if (dl.childElementCount > 0) {
            item.appendChild(dl);
        }

        if (this.hasRenderableJson(observation.data)) {
            item.appendChild(this.renderJsonBlock('data', observation.data));
        }

        const extras = this.observationExtras(observation.payload);
        if (this.hasRenderableJson(extras)) {
            item.appendChild(this.renderJsonBlock('payload', extras));
        }

        return item;
    },

    observationExtras(payload) {
        if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
            return {};
        }

        const extras = {};
        for (const [key, value] of Object.entries(payload)) {
            if (['from', 'to', 'predicate', 'note', 'data', 'event'].includes(key)) {
                continue;
            }
            extras[key] = value;
        }

        return extras;
    },

    hasRenderableJson(value) {
        if (Array.isArray(value)) {
            return value.length > 0;
        }

        return Boolean(value) && typeof value === 'object' && Object.keys(value).length > 0;
    },

    renderJsonBlock(label, value) {
        const details = document.createElement('details');
        details.className = 'kg-json';
        const summary = document.createElement('summary');
        summary.textContent = label;
        const pre = document.createElement('pre');
        try {
            pre.textContent = JSON.stringify(value, null, 2);
        } catch {
            pre.textContent = String(value);
        }
        details.append(summary, pre);

        return details;
    },

    render() {
        this.renderGrid();
        this.renderCompass();
        this.renderLinks();
        this.renderNodes();
        this.renderTextLabels();
    },

    renderGrid() {
        const layer = this.elements.gridLayer;
        layer.innerHTML = '';

        const gridSize = 50;
        const width = this.config.width;
        const height = this.config.height;

        for (let x = 0; x <= width; x += gridSize) {
            layer.appendChild(this.createLine(x, 0, x, height, this.config.colors.grid, 0.5, 0.3));
        }

        for (let y = 0; y <= height; y += gridSize) {
            layer.appendChild(this.createLine(0, y, width, y, this.config.colors.grid, 0.5, 0.3));
        }
    },

    renderCompass() {
        this.elements.compassLayer.innerHTML = '';
    },

    edgeEndpoints(fromNode, toNode) {
        const dx = toNode.x - fromNode.x;
        const dy = toNode.y - fromNode.y;
        const length = Math.max(1, Math.hypot(dx, dy));
        const ux = dx / length;
        const uy = dy / length;
        const fromRadius = String(fromNode.id) === this.state.focusId ? this.config.focusedNodeRadius : this.config.nodeRadius;
        const toRadius = String(toNode.id) === this.state.focusId ? this.config.focusedNodeRadius : this.config.nodeRadius;

        return {
            x1: fromNode.x + ux * (fromRadius + 4),
            y1: fromNode.y + uy * (fromRadius + 4),
            x2: toNode.x - ux * (toRadius + 8),
            y2: toNode.y - uy * (toRadius + 8),
            dx,
            dy,
            length,
        };
    },

    renderLinks() {
        const layer = this.elements.linkLayer;
        layer.innerHTML = '';
        
        for (const link of this.state.links) {
            const fromNode = this.state.nodes.find(n => String(n.id) === String(link.from));
            const toNode = this.state.nodes.find(n => String(n.id) === String(link.to));
            
            if (!fromNode || !toNode || !Number.isFinite(fromNode.x) || !Number.isFinite(toNode.x)) continue;
            
            const isSelected = String(link.id) === this.state.selectedLinkId;
            const dimmed = this.state.searchQuery && !this.matchesQuery(fromNode) && !this.matchesQuery(toNode);
            const stroke = this.getLinkStroke(link, isSelected);
            const endpoints = this.edgeEndpoints(fromNode, toNode);
            const marker = link.disputed ? 'url(#kg-arrow-danger)' : link.permanent ? 'url(#kg-arrow-amber)' : 'url(#kg-arrow-steel)';

            const hitLine = this.createLine(
                endpoints.x1, endpoints.y1,
                endpoints.x2, endpoints.y2,
                'transparent',
                18,
                1,
                'kg-edge-hit'
            );
            hitLine.setAttribute('data-link-id', String(link.id));
            hitLine.setAttribute('vector-effect', 'non-scaling-stroke');
            hitLine.addEventListener('click', (e) => {
                e.stopPropagation();
                this.selectLink(link);
            });
            layer.appendChild(hitLine);
            
            const line = this.createLine(
                endpoints.x1, endpoints.y1,
                endpoints.x2, endpoints.y2,
                stroke.color,
                isSelected ? this.config.focusedLinkWidth : stroke.width,
                1,
                `kg-edge${isSelected ? ' is-selected' : ''}${dimmed ? ' is-dim' : ''}`
            );
            line.setAttribute('data-link-id', String(link.id));
            line.setAttribute('pointer-events', 'none');
            line.setAttribute('marker-end', marker);
            if (stroke.dash) {
                line.setAttribute('stroke-dasharray', stroke.dash);
            }
            layer.appendChild(line);
            
            const mx = (endpoints.x1 + endpoints.x2) / 2 + (-endpoints.dy / endpoints.length) * 16;
            const my = (endpoints.y1 + endpoints.y2) / 2 + (endpoints.dx / endpoints.length) * 16;
            const label = this.createText(mx, my, link.predicate, {
                'font-size': this.config.font.label,
                'font-family': this.config.font.family,
                'text-anchor': 'middle',
                'fill': link.permanent ? this.config.colors.permanentLink : this.config.colors.textSecondary,
            });
            label.setAttribute('class', `kg-edge-label${dimmed ? ' is-dim' : ''}`);
            label.addEventListener('click', (e) => {
                e.stopPropagation();
                this.selectLink(link);
            });
            layer.appendChild(label);
        }
    },

    getLinkStroke(link, isSelected) {
        if (link.disputed) {
            return {
                color: this.config.colors.disputedLink,
                width: this.config.linkWidth,
                dash: '5 4'
            };
        }
        
        if (link.permanent) {
            return {
                color: this.config.colors.permanentLink,
                width: isSelected ? this.config.focusedLinkWidth : '2',
                dash: ''
            };
        }
        
        const alpha = Math.max(0.28, Math.min(0.9, link.confidence / 1000));
        return {
            color: `rgba(138, 155, 176, ${alpha})`,
            width: isSelected ? this.config.focusedLinkWidth : this.config.linkWidth,
            dash: link.confidence < 400 ? '3 3' : ''
        };
    },

    renderNodes() {
        const layer = this.elements.nodeLayer;
        layer.innerHTML = '';
        
        for (const node of this.state.nodes) {
            const isFocused = String(node.id) === this.state.focusId;
            const isSelected = String(node.id) === this.state.selectedNodeId;
            const isHovered = String(node.id) === this.state.hoveredNode;
            const dimmed = this.state.searchQuery && !this.matchesQuery(node);
            
            const g = this.createElement('g');
            g.setAttribute('class', `kg-node${dimmed ? ' is-dim' : ''}${this.state.searchQuery && !dimmed ? ' is-match' : ''}`);
            g.setAttribute('data-node-id', String(node.id));
            g.setAttribute('tabindex', '0');
            g.setAttribute('role', 'button');
            g.setAttribute('aria-label', `Inspect ${node.name}`);
            g.style.cursor = 'pointer';
            
            const outerRadius = isHovered ? 20 : 16;
            const outerCircle = this.createCircle(node.x, node.y, outerRadius, 'transparent', 'transparent', 0);
            g.appendChild(outerCircle);
            
            const radius = isFocused ? this.config.focusedNodeRadius : this.config.nodeRadius;
            const strokeWidth = isFocused ? 2 : 1.25;
            const strokeColor = isFocused ? this.config.colors.focusedNodeStroke : this.config.colors.nodeStroke;
            const fillColor = isFocused ? this.config.colors.focusedNode : this.config.colors.nodeFill;
            
            const circle = this.createCircle(node.x, node.y, radius, fillColor, strokeColor, strokeWidth);
            circle.setAttribute('class', 'kg-node-dot');
            g.appendChild(circle);
            
            g.addEventListener('click', (e) => {
                e.stopPropagation();
                this.selectNode(node);
            });

            g.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    e.stopPropagation();
                    this.selectNode(node);
                    this.elements.svg.querySelector(`[data-node-id="${CSS.escape(String(node.id))}"]`)?.focus({ preventScroll: true });
                }
            });
            
            g.addEventListener('mouseenter', () => {
                this.state.hoveredNode = String(node.id);
                this.renderNodes();
            });
            
            g.addEventListener('mouseleave', () => {
                this.state.hoveredNode = null;
                this.renderNodes();
            });
            
            // Drag handlers for moving nodes
            g.addEventListener('mousedown', (e) => {
                if (this.state.isDragging || this.state.draggingNode) return;
                
                this.state.draggingNode = node;
                this.state.dragStart = { 
                    x: e.clientX, 
                    y: e.clientY, 
                    nodeX: node.x, 
                    nodeY: node.y 
                };
                e.stopPropagation();
                e.preventDefault();
            });
            
            layer.appendChild(g);
        }
    },

    saveNodePosition(node) {
        // Save node position to localStorage
        try {
            const positions = JSON.parse(localStorage.getItem('kg-node-positions') || '{}');
            positions[node.id] = { x: node.x, y: node.y };
            localStorage.setItem('kg-node-positions', JSON.stringify(positions));

            // Keep the in-memory copy in step, or the next layout snaps the
            // node back to where it was before the drag.
            this.state.savedPositions = positions;
        } catch (e) {
            console.warn('Failed to save node position:', e);
        }
    },

    // Loading state helpers
    setLoading(formId, isLoading = true) {
        if (isLoading) {
            this.state.loadingForms.add(formId);
        } else {
            this.state.loadingForms.delete(formId);
        }
        this.updateLoadingIndicators();
    },

    updateLoadingIndicators() {
        const forms = document.querySelectorAll('form[data-ajax]');
        forms.forEach(form => {
            const formId = form.id;
            const isLoading = this.state.loadingForms.has(formId);
            const submitBtn = form.querySelector('button[type="submit"]');
            
            if (submitBtn) {
                submitBtn.disabled = isLoading;
                if (isLoading) {
                    submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
                    const originalText = submitBtn.dataset.originalText || submitBtn.textContent;
                    submitBtn.dataset.originalText = originalText;
                    submitBtn.textContent = 'Processing...';
                } else {
                    submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                    if (submitBtn.dataset.originalText) {
                        submitBtn.textContent = submitBtn.dataset.originalText;
                    }
                }
            }
        });
    },

    renderTextLabels() {
        const layer = this.elements.textLayer;
        layer.innerHTML = '';
        
        for (const node of this.state.nodes) {
            if (!Number.isFinite(node.x) || !Number.isFinite(node.y)) {
                continue;
            }

            const isHovered = String(node.id) === this.state.hoveredNode;

            // Name label
            const name = this.createText(node.x, node.y + 22, node.name, {
                'font-size': this.config.font.size,
                'font-family': this.config.font.family,
                'text-anchor': 'middle',
                'fill': isHovered ? this.config.colors.text : this.config.colors.textSecondary,
            });
            name.setAttribute('class', `kg-node-label${this.state.searchQuery && !this.matchesQuery(node) ? ' is-dim' : ''}`);
            name.style.cursor = 'pointer';
            name.addEventListener('click', (event) => {
                event.stopPropagation();
                this.selectNode(node);
            });

            layer.appendChild(name);
        }
    },

    createLine(x1, y1, x2, y2, stroke, strokeWidth, opacity = 1, className = '') {
        const line = this.createElement('line');
        line.setAttribute('x1', String(x1));
        line.setAttribute('y1', String(y1));
        line.setAttribute('x2', String(x2));
        line.setAttribute('y2', String(y2));
        line.setAttribute('stroke', stroke);
        line.setAttribute('stroke-width', String(strokeWidth));
        line.setAttribute('opacity', String(opacity));
        if (className) line.setAttribute('class', className);
        return line;
    },

    createCircle(cx, cy, r, fill, stroke, strokeWidth, opacity = 1, strokeDash = '') {
        const circle = this.createElement('circle');
        circle.setAttribute('cx', String(cx));
        circle.setAttribute('cy', String(cy));
        circle.setAttribute('r', String(r));
        circle.setAttribute('fill', fill);
        circle.setAttribute('stroke', stroke);
        circle.setAttribute('stroke-width', String(strokeWidth));
        circle.setAttribute('opacity', String(opacity));
        if (strokeDash) circle.setAttribute('stroke-dasharray', strokeDash);
        return circle;
    },

    createText(x, y, text, attrs = {}) {
        const textEl = this.createElement('text');
        textEl.setAttribute('x', String(x));
        textEl.setAttribute('y', String(y));
        textEl.textContent = text;
        
        for (const [key, value] of Object.entries(attrs)) {
            textEl.setAttribute(key, String(value));
        }
        
        return textEl;
    },

    applyForceLayout() {
        const nodes = this.state.nodes;
        const links = this.state.links;
        const center = { x: this.config.width / 2, y: this.config.height / 2 };

        if (nodes.length === 0) return;

        const savedPositions = this.state.savedPositions || {};
        const fixed = new Set();
        const unplaced = [];

        nodes.forEach((node, index) => {
            const saved = savedPositions[node.id];
            if (saved && Number.isFinite(saved.x) && Number.isFinite(saved.y)) {
                node.x = saved.x;
                node.y = saved.y;
                fixed.add(String(node.id));
            } else {
                const jitter = (this.hashNumber(node.id) % 100) / 1000;
                const angle = index * 2.399963229728653 + jitter;
                const radius = Math.min(220, 42 * Math.sqrt(index + 1));
                node.x = center.x + Math.cos(angle) * radius;
                node.y = center.y + Math.sin(angle) * radius;
                unplaced.push(node);
            }
            node.vx = 0;
            node.vy = 0;
        });

        if (unplaced.length === 0) return;

        const indexById = Object.fromEntries(nodes.map((node, index) => [String(node.id), index]));
        const edgePairs = links
            .map((link) => ({
                a: indexById[String(link.from)],
                b: indexById[String(link.to)],
                confidence: link.confidence ?? 0,
                permanent: !!link.permanent,
            }))
            .filter((link) => link.a !== undefined && link.b !== undefined);
        const iterations = nodes.length > 120 ? 150 : 220;
        const repulsionStrength = 45 * Math.sqrt(Math.max(1, nodes.length) / 2);

        for (let step = 0; step < iterations; step++) {
            for (let i = 0; i < nodes.length; i++) {
                for (let j = i + 1; j < nodes.length; j++) {
                    const a = nodes[i];
                    const b = nodes[j];
                    let dx = a.x - b.x;
                    let dy = a.y - b.y;
                    let distSq = dx * dx + dy * dy;
                    if (distSq < 0.01) {
                        dx = ((this.hashNumber(a.id) % 17) - 8) / 10;
                        dy = ((this.hashNumber(b.id) % 17) - 8) / 10;
                        distSq = dx * dx + dy * dy + 0.01;
                    }
                    const force = repulsionStrength / distSq;
                    const fx = dx * force;
                    const fy = dy * force;
                    a.vx += fx;
                    a.vy += fy;
                    b.vx -= fx;
                    b.vy -= fy;
                }
            }

            for (const edge of edgePairs) {
                const a = nodes[edge.a];
                const b = nodes[edge.b];
                const dx = b.x - a.x;
                const dy = b.y - a.y;
                const dist = Math.max(1, Math.sqrt(dx * dx + dy * dy));
                const desired = edge.permanent ? 118 : 138 + Math.max(0, 700 - edge.confidence) / 35;
                const spring = (dist - desired) * 0.012;
                const fx = (dx / dist) * spring;
                const fy = (dy / dist) * spring;
                a.vx += fx;
                a.vy += fy;
                b.vx -= fx;
                b.vy -= fy;
            }

            for (const node of nodes) {
                node.vx += (center.x - node.x) * 0.006;
                node.vy += (center.y - node.y) * 0.006;
                node.vx *= 0.78;
                node.vy *= 0.78;
                const speed = Math.sqrt(node.vx * node.vx + node.vy * node.vy);
                const ratio = speed > 16 ? 16 / speed : 1;
                if (!fixed.has(String(node.id))) {
                    node.x += node.vx * ratio;
                    node.y += node.vy * ratio;
                }
            }
        }
    },

    hashNumber(value) {
        let hash = 2166136261;
        for (const char of String(value)) {
            hash ^= char.charCodeAt(0);
            hash = Math.imul(hash, 16777619);
        }
        return hash >>> 0;
    },

    // Form handlers
    async handleNewEntitySubmit(e) {
        e.preventDefault();

        const form = e.target;

        await this.write(form.action, {
            method: 'POST',
            headers: this.getAjaxHeaders(),
            body: new FormData(form),
            formId: form.id,
            failure: 'Failed to create entry.',
            onSuccess: (data) => {
                if (data.entry) {
                    // Focus on new node — the reload it triggers lays the
                    // node out, so no optimistic coordinates are needed.
                    this.focusNode(data.entry.id);

                    const partial = (data.unresolved_related || []).length > 0;
                    this.showStatus(data.message || 'Entry created.', partial ? 'info' : 'success');
                }

                form.reset();
            },
        });
    },

    async handleNewLinkSubmit(e) {
        e.preventDefault();

        const form = e.target;

        await this.write(form.action, {
            method: 'POST',
            headers: this.getAjaxHeaders(),
            body: new FormData(form),
            formId: form.id,
            failure: 'Failed to create link.',
            onSuccess: (data) => {
                if (data.link) {
                    const link = this.toLink(data.link);
                    const existingIndex = this.state.links.findIndex(
                        (candidate) => String(candidate.id) === String(link.id),
                    );
                    if (existingIndex === -1) {
                        this.state.links.push(link);
                    } else {
                        this.state.links[existingIndex] = link;
                    }

                    const endpointsLoaded = [link.from, link.to].every(
                        (id) => this.state.nodes.some((node) => String(node.id) === String(id)),
                    );

                    if (!endpointsLoaded) {
                        this.loadData(link.from).then(() => {
                            const reloaded = this.state.links.find(
                                (candidate) => String(candidate.id) === String(link.id),
                            );
                            this.centerOnNode(link.from);
                            this.selectLink(reloaded ?? link);
                        });
                    } else {
                        this.selectLink(link);
                    }

                    this.showStatus(data.message || 'Link created.', 'success');
                }

                form.reset();
            },
        });
    },

    async handleFixLinkSubmit(e) {
        e.preventDefault();

        const form = e.target;
        const linkId = this.numericId(this.state.selectedLinkId);

        if (!linkId) return;

        // PHP only fills the input bag for POST and for url-encoded bodies.
        // A multipart PUT arrives empty, so the fields go as JSON.
        const payload = Object.fromEntries(
            [...new FormData(form).entries()].filter(([key]) => key !== '_token')
        );

        await this.write(this.linkUrl(linkId), {
            method: 'PUT',
            headers: this.getJsonHeaders(),
            body: JSON.stringify(payload),
            formId: form.id,
            failure: 'Failed to fix link.',
            onSuccess: (data) => {
                if (data.link) {
                    // Update link in state
                    const index = this.state.links.findIndex(l => String(l.id) === linkId);
                    if (index !== -1) {
                        this.state.links[index] = this.toLink(data.link);

                        // The inspector has to show the edge as it is now,
                        // not as it was before the fix.
                        this.showLink(this.state.links[index]);
                    }

                    this.render();
                    this.showStatus(data.message || 'Link fixed.', 'success');
                }
            },
        });
    },

    async handleConfirmLinkSubmit(e) {
        e.preventDefault();

        const linkId = this.numericId(this.state.selectedLinkId);
        if (!linkId) return;

        await this.write(this.linkUrl(linkId, '/confirm'), {
            method: 'POST',
            headers: this.getAjaxHeaders(),
            formId: 'kg-confirm-form',
            failure: 'Failed to confirm link.',
            onSuccess: (data) => {
                if (data.link) {
                    const link = this.state.links.find(l => String(l.id) === linkId);
                    if (link) {
                        link.confidence = data.link.confidence;
                        if (Array.isArray(data.link.observations)) {
                            link.observations = data.link.observations;
                        }
                        if (Number.isFinite(Number(data.link.observation_count))) {
                            link.observation_count = Number(data.link.observation_count);
                        }
                        this.render();
                        this.showLink(link);
                    }
                }

                this.showStatus(data.message || 'Link confirmed.', 'success');
            },
        });
    },

    async handlePermanentLinkSubmit(e, isPermanent) {
        e.preventDefault();

        const linkId = this.numericId(this.state.selectedLinkId);
        if (!linkId) return;

        await this.write(this.linkUrl(linkId, '/permanent'), {
            method: 'POST',
            headers: this.getJsonHeaders(),
            body: JSON.stringify({ permanent: isPermanent }),
            formId: isPermanent ? 'kg-permanent-form' : 'kg-unpermanent-form',
            failure: 'Failed to update permanent status.',
            onSuccess: (data) => {
                if (data.link) {
                    const link = this.state.links.find(l => String(l.id) === linkId);
                    if (link) {
                        link.permanent = data.link.permanent;
                        link.confidence = data.link.confidence;
                        if (Array.isArray(data.link.observations)) {
                            link.observations = data.link.observations;
                        }
                        if (Number.isFinite(Number(data.link.observation_count))) {
                            link.observation_count = Number(data.link.observation_count);
                        }
                        this.render();
                        this.showLink(link);
                    }
                }

                this.showStatus(data.message || (isPermanent ? 'Link marked permanent.' : 'Permanent lock lifted.'), 'success');
            },
        });
    },

    async handleRetractLinkSubmit(e) {
        e.preventDefault();

        await this.retractSelectedLink();
    },

    handleNodeEdit(e) {
        e.preventDefault();
        
        const nodeId = this.numericId(this.state.selectedNodeId);
        if (!nodeId) return;
        
        // Redirect to edit page
        window.location.href = `/console/knowledge/${encodeURIComponent(nodeId)}/edit`;
    },

    handleDelete() {
        if (this.state.selectedNodeId) {
            if (confirm('Delete this node? Its links and observations go with it.')) {
                this.deleteNode(this.state.selectedNodeId);
            }
        } else if (this.state.selectedLinkId) {
            this.retractSelectedLink();
        }
    },

    async deleteNode(nodeId) {
        const id = this.numericId(nodeId);
        if (!id) return;

        await this.write(this.entryUrl(id), {
            method: 'DELETE',
            headers: this.getAjaxHeaders(),
            failure: 'Failed to delete node.',
            onError: (error) => console.error('Error deleting node:', error),
            onSuccess: (data) => {
                this.state.nodes = this.state.nodes.filter(n => String(n.id) !== id);
                this.state.links = this.state.links.filter(l =>
                    String(l.from) !== id && String(l.to) !== id
                );

                this.renderEntityList();
                this.clearSelection();

                this.showStatus(data.message || 'Node deleted.', 'success');
                this.render();
            },
        });
    },

    async retractSelectedLink() {
        const linkId = this.numericId(this.state.selectedLinkId);
        if (!linkId) return;

        if (!confirm('Retract this link? Only you can bring it back — agents cannot re-assert it.')) {
            return;
        }

        await this.write(this.linkUrl(linkId, '/retract'), {
            method: 'POST',
            headers: this.getAjaxHeaders(),
            formId: 'kg-retract-form',
            failure: 'Failed to retract link.',
            onSuccess: (data) => {
                this.state.links = this.state.links.filter(l => String(l.id) !== linkId);

                this.clearSelection();

                this.showStatus(data.message || 'Link retracted.', 'success');
            },
        });
    },

    showStatus(message, type = 'info') {
        const existing = document.querySelectorAll('.kg-status-message');
        existing.forEach(el => el.remove());
        
        const statusEl = document.createElement('div');
        statusEl.className = `kg-status-message fixed bottom-4 left-4 px-4 py-2 font-mono text-xs rounded ${
            type === 'error' ? 'bg-red-900/50 text-red-400 border border-red-600' :
            type === 'success' ? 'bg-green-900/50 text-green-400 border border-green-600' :
            'bg-void/80 text-steel border border-border'
        }`;
        statusEl.textContent = message;
        statusEl.style.zIndex = '1000';
        
        document.body.appendChild(statusEl);
        
        setTimeout(() => {
            statusEl.remove();
        }, 5000);
    },
};

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('knowledge-graph');
    if (root) {
        KnowledgeGraphSimple.init(root).catch((error) => {
            console.error('Failed to start the graph viewer:', error);
            KnowledgeGraphSimple.showStatus('The graph viewer could not start. Please reload the page.', 'error');
        });
    }
});
