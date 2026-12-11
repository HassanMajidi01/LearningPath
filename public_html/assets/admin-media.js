document.querySelectorAll('[data-media-picker]').forEach((picker) => {
    const form = picker.closest('form');
    const select = picker.querySelector('[data-media-selection]');
    const file = picker.querySelector('[data-media-file]');
    const alt = picker.querySelector('[data-media-alt]');
    const preview = picker.querySelector('[data-media-preview]');
    const remove = picker.querySelector('[data-media-remove]');
    const original = preview.getAttribute('src');
    const originalAlt = alt.value;
    let objectUrl;
    function refresh() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = file.files[0] ? URL.createObjectURL(file.files[0]) : null;
        const src = remove?.checked ? null : objectUrl || select.selectedOptions[0]?.dataset.src || original;
        if (src) preview.src = src;
        else preview.removeAttribute('src');
        preview.alt = alt.value;
        preview.hidden = !src;
    }
    select.addEventListener('change', () => {
        file.value = '';
        if (remove) remove.checked = false;
        alt.value = select.selectedOptions[0]?.dataset.alt ?? originalAlt;
        refresh();
    });
    file.addEventListener('change', () => {
        if (file.files.length) {
            select.value = '';
            if (remove) remove.checked = false;
        }
        refresh();
    });
    remove?.addEventListener('change', refresh);
    alt.addEventListener('input', refresh);

    const search = picker.querySelector('[data-media-search]');
    search.addEventListener('click', async () => {
        const status = picker.querySelector('[data-media-message]');
        const target = new URL(search.dataset.mediaSearch, location.href);
        target.searchParams.set('q', picker.querySelector('[data-media-query]').value);
        search.disabled = true;
        status.textContent = '';
        try {
            const response = await fetch(target);
            if (!response.ok) throw new Error();
            const items = await response.json();
            const selected = select.value ? select.selectedOptions[0] : null;
            select.replaceChildren(select.options[0]);
            if (selected) select.add(selected);
            for (const item of items) {
                if (selected?.value === String(item.id)) continue;
                const option = new Option(item.name, item.id);
                option.dataset.src = item.src;
                option.dataset.alt = item.alt ?? '';
                select.add(option);
            }
            if (selected) select.value = selected.value;
            if (!items.length) status.textContent = 'تصویری پیدا نشد.';
        } catch {
            status.textContent = 'جست‌وجوی کتابخانه انجام نشد.';
        } finally {
            search.disabled = false;
        }
    });

    const insert = picker.querySelector('[data-insert-media]');
    const content = form.querySelector('[name="content_html"]');
    insert?.addEventListener('click', async () => {
        const status = picker.querySelector('[data-media-message]');
        const start = content.selectionStart;
        const end = content.selectionEnd;
        insert.disabled = true;
        status.textContent = '';
        try {
            let src = select.selectedOptions[0]?.dataset.src;
            if (file.files[0]) {
                const payload = new FormData();
                payload.set('_token', form.elements._token.value);
                payload.set('image_upload', file.files[0]);
                payload.set('image_alt', alt.value);
                const response = await fetch(insert.dataset.uploadUrl, { method: 'POST', body: payload });
                if (!response.headers.get('Content-Type')?.includes('application/json')) {
                    throw new Error('بارگذاری تصویر انجام نشد.');
                }
                const data = await response.json();
                if (!response.ok) throw new Error(data.error);
                const option = new Option(data.name, data.id, true, true);
                option.dataset.src = data.src;
                option.dataset.alt = alt.value;
                select.add(option);
                file.value = '';
                src = data.src;
                refresh();
            }
            if (!src) throw new Error('یک تصویر انتخاب کنید.');
            const image = document.createElement('img');
            image.src = src;
            image.alt = alt.value;
            content.setRangeText(image.outerHTML, start, end, 'end');
            content.focus();
        } catch (error) {
            status.textContent = error.message || 'افزودن تصویر انجام نشد.';
        } finally {
            insert.disabled = false;
        }
    });
});
