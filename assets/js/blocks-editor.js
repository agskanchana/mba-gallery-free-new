/**
 * The MBA Gallery blocks in the block editor.
 *
 * window.medbeafgalleryBlocks is what an add-on's blocks build on:
 *   icon                          the plugin's icon
 *   Preview({kind, atts, title})  the shortcode as visitors see it, in a frame
 *   Options({options, sections, values, onChange})  the settings in the sidebar
 *   register(name, settings)      register a block whose content is made on the server
 *
 * Only the public parts of WordPress are used (wp.blocks, wp.element,
 * wp.components, wp.blockEditor, wp.i18n). A choice nobody made is not stored.
 */
(function (wp, shared) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.components || !wp.blockEditor || !wp.i18n || !shared || !shared.data) {
        return;
    }

    var el = wp.element.createElement;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var useRef = wp.element.useRef;
    var __ = wp.i18n.__;
    var sprintf = wp.i18n.sprintf;
    var components = wp.components;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var useBlockProps = wp.blockEditor.useBlockProps;
    var data = shared.data;

    function isSet(value) {
        return value !== undefined && value !== null && value !== '';
    }

    // The plugin's icon: a before/after slider in two colours.
    var icon = el('svg', { xmlns: 'http://www.w3.org/2000/svg', width: 24, height: 24, viewBox: '0 0 20 20', 'aria-hidden': true, focusable: false },
        el('rect', { x: 1, y: 2, width: 18, height: 16, rx: 4, fill: '#fff' }),
        el('path', { d: 'M5 3h4v14H5a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3z', fill: '#ff8a3d' }),
        el('path', { d: 'M11 3h4a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3h-4z', fill: '#12b5a6' }),
        el('circle', { cx: 10, cy: 10, r: 4, fill: '#fff' }),
        el('path', { d: 'M9 7.75v4.5L6.75 10zM11 7.75v4.5L13.25 10z', fill: '#173b57' })
    );

    /** The shortcode in a frame of its own; loads again after a change of its options. */
    function Preview(props) {
        var atts = {};
        Object.keys(props.atts || {}).forEach(function (name) {
            if (isSet(props.atts[name])) {
                atts[name] = String(props.atts[name]);
            }
        });
        var wanted = JSON.stringify(atts);
        var shownState = useState(wanted);
        var shown = shownState[0];
        var setShown = shownState[1];
        var loadingState = useState(true);
        var loading = loadingState[0];
        var setLoading = loadingState[1];
        var heightState = useState(0);
        var height = heightState[0];
        var setHeight = heightState[1];
        var frame = useRef(null);

        // The preview says how tall it is. Listen in the window the frame is in: the
        // editor draws the page in a frame of its own.
        useEffect(function () {
            var view = frame.current && frame.current.ownerDocument.defaultView;
            if (!view) {
                return undefined;
            }
            var listen = function (event) {
                var said = event.data && event.data.medbeafgalleryPreviewHeight;
                if (frame.current && event.source === frame.current.contentWindow && typeof said === 'number' && said > 0) {
                    setHeight(Math.min(said, 2000));
                }
            };
            view.addEventListener('message', listen);
            return function () {
                view.removeEventListener('message', listen);
            };
        }, []);

        useEffect(function () {
            if (wanted === shown) {
                return undefined;
            }
            // Wait until typing has stopped.
            var timer = setTimeout(function () {
                setLoading(true);
                setShown(wanted);
            }, 400);
            return function () {
                clearTimeout(timer);
            };
        }, [wanted, shown]);

        return el('div', { className: 'medbeafgallery-embed', 'aria-busy': loading },
            loading && el('div', { className: 'medbeafgallery-embed-loading' },
                el(components.Spinner, null),
                __('Loading the preview…', 'medical-before-after-gallery')
            ),
            el('iframe', {
                ref: frame,
                className: 'medbeafgallery-embed-frame',
                style: height ? { height: height } : undefined,
                title: props.title,
                tabIndex: -1,
                src: data.previewUrl + '&medbeafgallery_embed_preview=' + encodeURIComponent(props.kind) + '&atts=' + encodeURIComponent(shown),
                onLoad: function () {
                    setLoading(false);
                }
            })
        );
    }

    /** Choices, with one more for a stored value that is not among them (any more). */
    function withStored(choices, value) {
        if (value === '' || choices.some(function (choice) { return choice.value === value; })) {
            return choices;
        }
        return choices.concat({
            value: value,
            /* translators: %s: a stored value, e.g. the name of a deleted category */
            label: sprintf(__('%s (not available now)', 'medical-before-after-gallery'), value)
        });
    }

    /** One setting. Its first choice is "not set": what the gallery then does. */
    function Option(props) {
        var option = props.option;
        var value = isSet(props.value) ? String(props.value) : '';

        if (option.type === 'number') {
            return el(components.TextControl, {
                label: option.label,
                help: option.help || undefined,
                type: 'number',
                min: option.min,
                max: option.max,
                placeholder: option.unset,
                value: value,
                onChange: function (next) {
                    props.onChange(option.name, next);
                },
                __next40pxDefaultSize: true,
                __nextHasNoMarginBottom: true
            });
        }

        if (value === '' && !(option.choices || []).length) {
            // Nothing to choose from: say what it is.
            return el(components.BaseControl, { label: option.label, __nextHasNoMarginBottom: true }, el('div', null, option.unset));
        }
        return el(components.SelectControl, {
            label: option.label,
            help: option.help || undefined,
            options: [{ value: '', label: option.unset }].concat(withStored(option.choices, value)),
            value: value,
            onChange: function (next) {
                props.onChange(option.name, next);
            },
            __next40pxDefaultSize: true,
            __nextHasNoMarginBottom: true
        });
    }

    /** Whether a setting that depends on another one applies now. */
    function applies(option, values) {
        return Object.keys(option.onlyWhen || {}).every(function (key) {
            var not = key.slice(-1) === '!';
            var other = values[not ? key.slice(0, -1) : key];
            var same = (isSet(other) ? String(other) : '') === String(option.onlyWhen[key]);
            return not ? !same : same;
        });
    }

    /** The settings of a block, grouped in the sidebar. `own`: what stands in the place of a setting, by its name. */
    function Options(props) {
        var own = props.own || {};
        var first = true;
        return Object.keys(props.sections).map(function (section) {
            var options = props.options.filter(function (option) {
                return option.section === section && own[option.name] !== null && (own[option.name] || applies(option, props.values));
            });
            if (!options.length) {
                return null;
            }
            var open = first;
            first = false;
            return el(components.PanelBody, { key: section, title: props.sections[section], initialOpen: open },
                options.map(function (option) {
                    return el('div', { key: option.name, className: 'medbeafgallery-embed-option medbeafgallery-embed-option-' + option.name, style: { marginBottom: 16 } },
                        own[option.name] || el(Option, { option: option, value: props.values[option.name], onChange: props.onChange })
                    );
                })
            );
        });
    }

    function register(name, settings) {
        if (wp.blocks.getBlockType(name)) {
            return;
        }
        wp.blocks.registerBlockType(name, {
            icon: settings.icon || icon,
            edit: settings.edit,
            // Nothing but the choices is stored in the page.
            save: function () {
                return null;
            }
        });
    }

    shared.icon = icon;
    shared.isSet = isSet;
    shared.Preview = Preview;
    shared.Options = Options;
    shared.register = register;

    // ── The gallery ──────────────────────────────────────────────────────────

    /** The chosen options by name, this plugin's and an add-on's together. */
    function galleryValues(attributes) {
        var values = {};
        var addon = attributes.addon_options && typeof attributes.addon_options === 'object' ? attributes.addon_options : {};
        Object.keys(addon).forEach(function (name) {
            if (data.gallery.core.indexOf(name) === -1) {
                values[name] = addon[name];
            }
        });
        data.gallery.core.forEach(function (name) {
            values[name] = attributes[name];
        });
        return values;
    }

    /** All cases, all starting with one category, or only one category: `default_category` and `show_filters` as one question. */
    function WhichCases(props) {
        var category = isSet(props.category) ? String(props.category) : '';
        var last = useRef('');
        if (category !== '') {
            last.current = category;
        }
        var which = category === '' ? 'all' : (props.only ? 'only' : 'start');

        return el(wp.element.Fragment, null,
            el(components.RadioControl, {
                label: props.option.label,
                selected: which,
                options: [
                    { value: 'all', label: props.option.unset },
                    { value: 'start', label: __('All, starting with one category', 'medical-before-after-gallery') },
                    { value: 'only', label: __('Only one category', 'medical-before-after-gallery') }
                ],
                onChange: function (next) {
                    props.onChange({
                        default_category: next === 'all' ? '' : last.current || props.option.choices[0].value,
                        show_filters: next === 'only' ? 'false' : ''
                    });
                }
            }),
            category !== '' && el('div', { style: { marginTop: 12 } },
                el(components.SelectControl, {
                    label: __('Category', 'medical-before-after-gallery'),
                    options: withStored(props.option.choices, category),
                    value: category,
                    onChange: function (next) {
                        props.onChange({ default_category: next });
                    },
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                })
            )
        );
    }

    function GalleryEdit(props) {
        var values = galleryValues(props.attributes);
        var byName = {};
        data.gallery.options.forEach(function (option) {
            byName[option.name] = option;
        });

        /** Several choices at once are one step for Undo. */
        function set(chosen) {
            var next = {};
            Object.keys(chosen).forEach(function (name) {
                var value = isSet(chosen[name]) ? String(chosen[name]) : undefined;
                if (data.gallery.core.indexOf(name) !== -1) {
                    next[name] = value;
                    return;
                }
                // Leave every other add-on option as it is, also ones this version does not know.
                var addon = Object.assign({}, next.addon_options || props.attributes.addon_options);
                if (value === undefined) {
                    delete addon[name];
                } else {
                    addon[name] = value;
                }
                next.addon_options = Object.keys(addon).length ? addon : undefined;
            });
            props.setAttributes(next);
        }

        function change(name, value) {
            var chosen = {};
            chosen[name] = value;
            set(chosen);
        }

        var own = {};
        var category = byName.default_category;
        if (category && (category.choices.length || isSet(values.default_category))) {
            own.default_category = el(WhichCases, { option: category, category: values.default_category, only: values.show_filters === 'false', onChange: set });
            own.show_filters = null;
        }
        // Which gallery it is, and below it the way to its settings.
        var address = data.gallery.editLinks[isSet(values.gallery) ? values.gallery : ''] || data.gallery.editLinks[''];
        var link = address && el(components.ExternalLink, { href: address }, __('Edit this gallery', 'medical-before-after-gallery'));
        if (byName.gallery) {
            own.gallery = el(wp.element.Fragment, null,
                el(Option, { option: byName.gallery, value: values.gallery, onChange: change }),
                link && el('div', { style: { marginTop: 8 } }, link)
            );
        }

        return el(wp.element.Fragment, null,
            el(InspectorControls, null,
                el(Options, { sections: data.gallery.sections, options: data.gallery.options, values: values, onChange: change, own: own }),
                link && !byName.gallery && el(components.PanelBody, null, link)
            ),
            el('div', useBlockProps(),
                el(Preview, { kind: 'gallery', atts: values, title: __('Preview of the gallery', 'medical-before-after-gallery') })
            )
        );
    }

    register('medbeafgallery/gallery', { edit: GalleryEdit });
})(window.wp, window.medbeafgalleryBlocks);
