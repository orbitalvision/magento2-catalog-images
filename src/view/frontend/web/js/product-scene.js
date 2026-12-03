define([], function () {
    'use strict';

    // OV25 accepts selection IDs. Resolve those IDs from this product's live SKU catalogue.
    function findSelection(options, sku) {
        const matches = [];
        for (const option of options) {
            for (const group of option.groups) {
                for (const selection of group.selections) {
                    if (selection.sku === sku) {
                        matches.push({optionId: option.id, groupId: group.id, selectionId: selection.id});
                    }
                }
            }
        }
        return matches.length === 1 ? matches[0] : null;
    }

    return function mountScene(stage, url, title, onStatus) {
        const origin = new URL(url).origin;
        const frame = document.createElement('iframe');
        frame.className = 'ov-scene';
        frame.title = title;
        frame.allow = 'fullscreen';
        frame.tabIndex = -1;
        frame.setAttribute('aria-hidden', 'true');
        let state;
        let busy = true;
        let desired = [];
        let lastSent = 0;
        let started = Date.now();
        let retry;
        let error = false;

        function sync() {
            clearTimeout(retry);
            if (error) {
                onStatus('The 3D view is unavailable. You can still view the product photo.', false);
                return;
            }
            if (!busy && state && desired.length) {
                const selections = desired.map(sku => findSelection(state.options, sku));
                if (selections.includes(null)) {
                    onStatus('3D is unavailable for this combination. Showing the selected photo.', false);
                    return;
                }
                // Apply one change at a time. A renderer can ignore commands while loading materials.
                const next = selections.find(target => !state.selectedSelections.some(
                    current => current.optionId === target.optionId && current.selectionId === target.selectionId
                ));
                if (!next) {
                    onStatus('', true);
                    return;
                }
                if (Date.now() - lastSent >= 800) {
                    frame.contentWindow.postMessage({type: 'SELECT_SELECTION', payload: JSON.stringify(next)}, origin);
                    lastSent = Date.now();
                }
            }
            if (Date.now() - started > 60000) {
                onStatus('The 3D view is taking longer than expected. Showing the selected photo.', false);
                return;
            }
            onStatus('Loading the selected sofa in 3D…', false);
            retry = setTimeout(sync, 850);
        }

        function receive(event) {
            if (event.source !== frame.contentWindow || event.origin !== origin) return;
            const message = event.data;
            if (!['CONFIGURATOR_STATE', 'IS_LOADING', 'ERROR'].includes(message?.type)) return;
            let value = message.payload;
            try {
                if (typeof value === 'string') value = JSON.parse(value);
            } catch {
                return;
            }
            if (message.type === 'ERROR') error = true;
            if (message.type === 'IS_LOADING' && typeof value === 'boolean') busy = value;
            if (message.type === 'CONFIGURATOR_STATE' && value?.options?.length && Array.isArray(value.selectedSelections)) {
                state = value;
                error = false;
            }
            sync();
        }

        // Register the listener first. This is the only assignment to src on this product page.
        window.addEventListener('message', receive);
        frame.src = url;
        stage.append(frame);
        return {
            select(fabric, leg) {
                desired = [fabric, leg].filter(Boolean);
                started = Date.now();
                lastSent = 0;
                sync();
            },
            show(visible) {
                frame.classList.toggle('is-visible', visible);
                frame.tabIndex = visible ? 0 : -1;
                frame.setAttribute('aria-hidden', String(!visible));
            }
        };
    };
});
