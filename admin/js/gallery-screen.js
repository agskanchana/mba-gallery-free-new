/**
 * MBA Gallery > first screen without a Pro add-on (admin/gallery-screen.php): the preview beside
 * the settings, Save without leaving the page, Undo, and "Put it on a page". The form works
 * without any of it.
 */
(function () {
    'use strict';
    var root = document.getElementById('medbeafgallery-gs'), form = document.getElementById('medbeafgallery-gs-form');
    if (!root || !form || !window.medbeafgalleryGalleryScreen) { return; }
    var data = window.medbeafgalleryGalleryScreen, text = data.text;
    var DESIGN = ['gallery_primary_color', 'category_display_mode', 'card_style', 'photo_backdrop', 'rollup_subcategory_counts'];
    var save = part('save'), undo = part('undo'), colour = document.getElementById('gallery_primary_color'), wrong = part('colour-wrong');

    function part(name) { return document.getElementById('medbeafgallery-gs-' + name); }
    function each(selector, does) { Array.prototype.forEach.call(root.querySelectorAll(selector), does); }

    /* ── What the form says ── */

    /** The fields a person can change, from this page or from one that was fetched. */
    function fields(from) {
        return Array.prototype.filter.call(from.elements, function (field) { return field.name && field.type !== 'hidden' && field.type !== 'submit'; });
    }
    function read(from) {
        var state = {};
        fields(from || form).forEach(function (field) {
            if (field.type === 'radio') { if (field.checked) { state[field.name] = field.value; } } else { state[field.name] = field.type === 'checkbox' ? field.checked : field.value.trim(); }
        });
        return state;
    }
    function write(state) {
        fields(form).forEach(function (field) {
            if (!Object.prototype.hasOwnProperty.call(state, field.name)) { return; }
            if (field.type === 'radio') { field.checked = field.value === state[field.name]; } else if (field.type === 'checkbox') { field.checked = state[field.name]; } else if (field.value.trim() !== state[field.name]) { field.value = state[field.name]; }
        });
        show();
    }
    function same(a, b) { return JSON.stringify(a) === JSON.stringify(b); }

    /** Plain rules, as the server has them: a hex code, or a linear or radial gradient. */
    function isColour(value) {
        return /^#([a-f0-9]{3}|[a-f0-9]{6})$/i.test(value) || (value.length < 500 && /^(linear|radial)-gradient\([#a-z0-9\s.,%()+-]+\)$/i.test(value) && !/url|expression|var\(/i.test(value));
    }

    /* ── Changes, Undo, Save ── */

    var last = read(), saved = last, past = [], typing = '', busy = false, leaving = false;

    /** Everything on the screen that follows from the values. */
    function show() {
        var now = read(), dirty = !same(now, saved), good = isColour(now.gallery_primary_color), other = true;
        colour.setAttribute('aria-invalid', String(!good));
        wrong.textContent = good ? '' : text.colourWrong;
        each('[data-gs-colour]', function (dot) {
            var on = dot.getAttribute('data-gs-colour').toLowerCase() === now.gallery_primary_color.toLowerCase();
            dot.setAttribute('aria-pressed', String(on));
            other = other && !on;
        });
        part('colour-own').parentNode.classList.toggle('is-on', other && good);
        if (/^#[a-f0-9]{6}$/i.test(now.gallery_primary_color)) { part('colour-own').value = now.gallery_primary_color; }
        ['category_display_mode', 'card_style'].forEach(function (name) {
            var on = form.querySelector('[name="' + name + '"]:checked');
            part('help-' + name).textContent = (on && on.getAttribute('data-help')) || '';
        });
        part('crop-sizes').hidden = !now.cropping_enabled;
        undo.setAttribute('aria-disabled', String(!past.length));
        save.setAttribute('aria-disabled', String(busy || !dirty));
        save.textContent = busy ? text.saving : (dirty ? text.save : text.saved);
        return { now: now, dirty: dirty, good: good };
    }

    /** After every change: a step for Undo (one per field while somebody types), then the preview. */
    function changed(name, keepsOn) {
        var now;
        if (name === 'cropping_enabled' && !form.elements.cropping_enabled.checked) {
            // The sizes are hidden now: one that cannot be saved would hold up Save unseen.
            ['cropping_width', 'cropping_height'].forEach(function (side) { if (!form.elements[side].checkValidity()) { form.elements[side].value = saved[side]; } });
        }
        now = read();
        if (!same(now, last)) {
            if (!keepsOn || typing !== name) { past.push(last); }
            typing = keepsOn ? name : '';
            last = now;
        }
        if (show().good) { preview.show(now, name === 'photo_backdrop'); }
    }
    form.addEventListener('input', function (event) {
        var field = event.target;
        if (field.id === 'medbeafgallery-gs-colour-own') { colour.value = field.value; changed('gallery_primary_color', true); return; }
        if (field.name) { changed(field.name, field.type === 'text' || field.type === 'number'); }
    });
    form.addEventListener('focusout', function () { typing = ''; });
    each('[data-gs-colour]', function (dot) {
        dot.addEventListener('click', function () { colour.value = dot.getAttribute('data-gs-colour'); changed('gallery_primary_color', false); });
    });
    undo.addEventListener('click', function () {
        if (!past.length) { return; }
        last = past.pop();
        typing = '';
        write(last);
        preview.show(last, false);
        say(text.undone);
    });

    /** Send the form as it stands to the page it belongs to, as pressing Save without JavaScript would. */
    function send(again) {
        var body = new FormData(form);
        body.append('medbeafgallery_save_settings', '1');
        return page(body).then(function (answer) {
            if (answer && answer.getAttribute('data-saved') === '1') { return answer; }
            if (again) { throw new Error(text.saveFailed); }
            // The security code is too old: a new page has a new one.
            return page().then(function (fresh) {
                if (!fresh) { throw new Error(text.loggedOut); }
                form.elements._wpnonce.value = fresh.querySelector('form [name="_wpnonce"]').value;
                return send(true);
            });
        });
    }
    /** Ask for this screen; null when something else comes back (a login page). */
    function page(body) {
        return window.fetch(form.action, { method: body ? 'POST' : 'GET', body: body, credentials: 'same-origin', cache: 'no-store' }).then(function (answer) { return answer.text(); }).then(function (html) {
            return new DOMParser().parseFromString(html, 'text/html').getElementById(root.id);
        }, function () { throw new Error(text.saveFailed); });
    }
    function store() {
        var state = show(), sent = state.now;
        if (busy || !state.dirty) { return; }
        if (!state.good) { colour.focus(); return; }
        if (!form.reportValidity()) { return; } // The browser says which number is not possible.
        busy = true;
        show();
        send(false).then(function (answer) {
            var now = read(), kept = read(answer.querySelector('form')), fix = {};
            // What the server made of it, except where somebody went on changing meanwhile.
            Object.keys(now).forEach(function (name) { fix[name] = now[name] === sent[name] ? kept[name] : now[name]; });
            busy = false;
            saved = kept;
            last = fix;
            write(fix);
            say(text.savedNote);
        }, function (error) {
            busy = false;
            show();
            say(error.message || text.saveFailed, true);
        });
    }
    form.addEventListener('submit', function (event) {
        if (!window.fetch || !window.DOMParser) { leaving = true; return; }
        event.preventDefault();
        store();
    });
    document.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 's') { event.preventDefault(); store(); }
    });
    window.addEventListener('beforeunload', function (event) {
        if (leaving || same(read(), saved)) { return; }
        event.preventDefault();
        event.returnValue = '';
    });

    /* ── Messages ── */

    var toast = part('toast'), toastTimer;
    function say(message, stays) {
        clearTimeout(toastTimer);
        toast.textContent = message;
        toast.classList.add('is-shown');
        toastTimer = setTimeout(function () { toast.classList.remove('is-shown'); }, stays ? 9000 : 3500);
    }

    /* ── The preview: a new page loads behind the old one and takes its place when it can be looked at ── */

    var preview = (function () {
        var box = part('live'), note = box.querySelector('p'), width = 1280, shown = null, drawn = '', wanted = null, loading = false, timer, count = 0;

        function address(state, open) {
            var query = DESIGN.map(function (name) {
                var value = state[name];
                return name + '=' + encodeURIComponent(value === true ? '1' : (value === false ? '0' : value || ''));
            });
            return data.previewUrl + '&' + query.join('&') + (open ? '&medbeafgallery_open_case=1' : '');
        }
        function visible() { return box.clientWidth > 0; }
        function fit(frame) {
            var scale = Math.min(1, box.clientWidth / width) || 1;
            frame.style.width = width + 'px';
            frame.style.height = Math.ceil(box.clientHeight / scale) + 'px';
            frame.style.left = Math.max(0, (box.clientWidth - width * scale) / 2) + 'px';
            frame.style.transform = 'scale(' + scale + ')';
        }
        function fitAll() { Array.prototype.forEach.call(box.querySelectorAll('iframe'), fit); }
        function tell(state, message) {
            box.setAttribute('data-state', state);
            note.textContent = message;
            if (state === 'failed') {
                var again = document.createElement('button');
                again.type = 'button';
                again.className = 'medbeafgallery-gs-btn';
                again.textContent = text.retry;
                again.addEventListener('click', start);
                note.appendChild(again);
            }
        }
        /** Load a page; done(failed) once, when it says that it can be looked at, or is no preview, or does not come. */
        function load(url, done) {
            var frame = document.createElement('iframe'), over = false, talks = false, wait;
            function end(failed) {
                if (over) { return; }
                over = true;
                clearTimeout(wait);
                window.removeEventListener('message', heard);
                done(frame, failed);
            }
            function heard(event) {
                var word = event.source === frame.contentWindow && event.data && event.data.medbeafgallerySettingsPreview;
                if (word === 'here') { talks = true; }
                if (word === 'ready') { end(false); }
            }
            frame.title = text.preview;
            fit(frame);
            frame.addEventListener('load', function () {
                var page = null;
                try { page = frame.contentDocument.querySelector('.medbeafgallery-gs-preview'); } catch (e) { page = null; }
                if (!page) { end(true); return; } // A login page, an error, or a website that forbids frames.
                clearTimeout(wait);
                wait = setTimeout(function () { end(false); }, talks ? 20000 : 5000);
            });
            window.addEventListener('message', heard);
            wait = setTimeout(function () { end(true); }, 25000);
            frame.src = url + '&n=' + (++count); // A new frame each time: one whose address changes would fill the Back button.
            box.appendChild(frame);
        }
        function start() {
            var want = wanted;
            clearTimeout(timer);
            if (loading || !want || !visible()) { return; }
            loading = true;
            tell('loading', text.loading);
            load(want.url, function (frame, failed) {
                var samples = null;
                loading = false;
                if (failed) {
                    box.removeChild(frame);
                } else {
                    try { if (shown && !want.open) { frame.contentWindow.scrollTo(0, shown.contentWindow.scrollY); } } catch (e) { samples = null; }
                    frame.className = 'is-shown';
                    if (shown) { box.removeChild(shown); }
                    shown = frame;
                    drawn = want.url;
                }
                if (wanted !== want) { start(); return; } // Changed while it was loading.
                if (failed) { tell('failed', text.previewFailed); return; }
                try { samples = shown.contentDocument.querySelector('[data-samples="1"]'); } catch (e) { samples = null; }
                tell('ready', samples ? text.samples : '');
            });
        }
        if (window.ResizeObserver) { new window.ResizeObserver(function () { fitAll(); if (!shown && !loading) { start(); } }).observe(box); } else { window.addEventListener('resize', fitAll); }
        part('open').addEventListener('click', function () { wanted = { url: address(read(), true), open: true }; start(); });

        return {
            show: function (state, open) {
                var url = address(state, open);
                if (wanted ? wanted.url === url : drawn === url) { return; }
                wanted = { url: url, open: open };
                clearTimeout(timer);
                timer = setTimeout(start, shown ? 350 : 0);
            },
            size: function (to) { width = to; fitAll(); },
            start: start
        };
    })();
    function size(to) {
        each('[data-gs-size]', function (button) { button.setAttribute('aria-pressed', String(Number(button.getAttribute('data-gs-size')) === to)); });
        preview.size(to);
    }
    each('[data-gs-size]', function (button) { button.addEventListener('click', function () { size(Number(button.getAttribute('data-gs-size'))); }); });
    if (window.innerWidth < 600) { size(390); }

    // On a narrow screen: the settings or the preview.
    each('[data-gs-side]', function (button) {
        button.addEventListener('click', function () {
            var side = button.getAttribute('data-gs-side');
            root.querySelector('.medbeafgallery-gs-cols').setAttribute('data-side', side);
            each('[data-gs-side]', function (other) { other.setAttribute('aria-pressed', String(other === button)); });
            if (side === 'look') { preview.start(); }
        });
    });

    /* ── Put it on a page ── */

    var dialog = part('page'), which = part('which'), first = part('first'), code = part('code');
    function number() { return first.value === '' ? 6 : Math.min(100, Math.max(1, Math.floor(Number(first.value)) || 1)); }
    function shortcode() {
        var choice = /^(start|only):(.*)$/.exec(which.value), out = '[medbeafgallery';
        if (choice) { out += ' default_category="' + choice[2] + '"' + (choice[1] === 'only' ? ' show_filters="false"' : ''); }
        code.textContent = out + (number() === 6 ? '' : ' items_per_page="' + number() + '"') + ']';
    }
    if (dialog.showModal) {
        root.querySelector('[data-gs-page]').addEventListener('click', function (event) { event.preventDefault(); dialog.showModal(); });
    } else {
        dialog.setAttribute('open', '');
        dialog.style.position = 'static';
    }
    dialog.addEventListener('input', shortcode);
    first.addEventListener('change', function () { first.value = number(); shortcode(); });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog || event.target.hasAttribute('data-gs-close')) { dialog.close(); }
    });
    part('copy').addEventListener('click', function () {
        var button = this, was = button.textContent;
        function done(worked) {
            if (!worked) { window.getSelection().selectAllChildren(code); }
            button.textContent = worked ? text.copied : was;
            // The dialog lies above the message at the bottom: the button says it.
            say(worked ? text.copied : text.copyFailed);
            setTimeout(function () { button.textContent = was; }, 2500);
        }
        function old() {
            var works = false;
            window.getSelection().selectAllChildren(code);
            try { works = document.execCommand('copy'); } catch (e) { works = false; }
            done(works);
        }
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(code.textContent).then(function () { done(true); }, old); } else { old(); }
    });

    // The jump links take more rows in some languages: a part they lead to must not stop under them.
    var jump = root.querySelector('.medbeafgallery-gs-jump');
    function height() { root.style.setProperty('--jump', jump.offsetHeight + 'px'); }
    if (window.ResizeObserver) { new window.ResizeObserver(height).observe(jump); } else { height(); }

    show();
    preview.show(last, false);
})();
