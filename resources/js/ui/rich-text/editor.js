/*
 * The description editor: Tiptap over a textarea[data-rich-text]. The textarea stays the form
 * field. The editor writes its HTML into it on every change and dispatches input, so the save
 * bar and the leave guard see the change. It offers only what the server keeps
 * (the app's description sanitizer) and writes each part in the shape the server stores,
 * so a save of untouched content never reads as a removal.
 */
import { Editor, Extension, wrappingInputRule } from '@tiptap/core';
import { Selection, TextSelection } from '@tiptap/pm/state';
import StarterKit from '@tiptap/starter-kit';
import Heading from '@tiptap/extension-heading';
import OrderedList from '@tiptap/extension-ordered-list';
import Underline from '@tiptap/extension-underline';
import Link from '@tiptap/extension-link';
import Image from '@tiptap/extension-image';
import Table from '@tiptap/extension-table';
import TableRow from '@tiptap/extension-table-row';
import TableHeader from '@tiptap/extension-table-header';
import TableCell from '@tiptap/extension-table-cell';
import { createEmbed } from './embed.js';
import { withMedia, holdUntilReady, mediaOnPage as libraryOnPage } from '../media-fields.js';
import { altFromName, embedHost, hrefAllowed, linkHref, plainToHtml, wouldLose, youtubeId } from './rules.js';

export var LOAD_NOTICE = "Part of this description can't be kept and will be removed when you save.";

var ICONS = {
    bold: '<path d="M6 12h9a4 4 0 0 1 0 8H7a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h7a4 4 0 0 1 0 8"/>',
    italic: '<path d="M19 4h-9"/><path d="M14 20H5"/><path d="M15 4 9 20"/>',
    underline: '<path d="M6 4v6a6 6 0 0 0 12 0V4"/><path d="M4 20h16"/>',
    bullets: '<path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M3 6h.01"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M8 6h13"/>',
    numbers: '<path d="M10 12h11"/><path d="M10 18h11"/><path d="M10 6h11"/><path d="M4 10h2"/><path d="M4 6h1v4"/><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>',
    quote: '<path d="M17 6H3"/><path d="M21 12H8"/><path d="M21 18H8"/><path d="M3 12v6"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
    image: '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
    video: '<path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/>',
    table: '<path d="M12 3v18"/><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/>',
    undo: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5 5.5 5.5 0 0 1-5.5 5.5H11"/>',
    redo: '<path d="m15 14 5-5-5-5"/><path d="M20 9H9.5A5.5 5.5 0 0 0 4 14.5 5.5 5.5 0 0 0 9.5 20H13"/>',
    chevron: '<path d="m6 9 6 6 6-6"/>',
    play: '<path d="M6 3l14 9-14 9z"/>',
    alert: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
};

function icon(name) {
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + (ICONS[name] || '') + '</svg>';
}

var mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');
var MOD = mac ? 'Cmd' : 'Ctrl';

/** A shortcut for people ("Ctrl+Shift+8") and for aria-keyshortcuts ("Control+Shift+8"). */
function keys(parts) {
    var shown = parts.map(function (p) { return p === 'Mod' ? MOD : p === 'Alt' && mac ? 'Option' : p; }).join('+');
    var aria = parts.map(function (p) { return p === 'Mod' ? (mac ? 'Meta' : 'Control') : p; }).join('+');
    return { shown: shown, aria: aria };
}

function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text;
    return node;
}

var uid = 0;
function nextId(prefix) { uid += 1; return prefix + '-' + uid; }

/* ---------------------------------------------------------------- the schema, in the stored shapes */

/** A picture with src and alt only, as a block, with its alt text editable in place. */
var PASTED_SRC = /^data:image\/(png|jpe?g|webp);base64,/i;
var Picture = Image.extend({
    draggable: false,
    parseHTML: function () {
        return [{
            tag: 'img[src]',
            getAttrs: function (img) {
                var src = img.getAttribute('src') || '';
                // A data: picture the server cannot store (GIF, SVG and the like) is not taken in.
                if (/^data:/i.test(src) && !PASTED_SRC.test(src)) return false;
                return {};
            },
        }];
    },
    addAttributes: function () {
        return {
            src: { default: null },
            alt: { default: null, renderHTML: function (a) { return { alt: a.alt || '' }; } },
        };
    },
    addNodeView: function () {
        return function (props) {
            var dom = el('div', 'rte-pic');
            dom.contentEditable = 'false';
            var img = document.createElement('img');
            img.draggable = false;
            var bar = el('div', 'rte-pic__bar');
            var fieldId = nextId('rte-alt');
            var label = el('label', 'rte-pic__label', 'Alt text');
            label.htmlFor = fieldId;
            var input = el('input', 'input rte-pic__alt');
            input.type = 'text';
            input.id = fieldId;
            input.maxLength = 255;
            input.autocomplete = 'off';
            if (!props.editor.isEditable) { input.readOnly = true; }
            var remove = el('button', 'btn btn--ghost btn--row rte-pic__remove', 'Remove');
            remove.type = 'button';
            remove.setAttribute('aria-label', 'Remove this picture');
            bar.appendChild(label);
            bar.appendChild(input);
            if (props.editor.isEditable) bar.appendChild(remove);
            dom.appendChild(img);
            dom.appendChild(bar);

            function at() { return typeof props.getPos === 'function' ? props.getPos() : null; }
            function draw(node) {
                img.src = node.attrs.src || '';
                img.alt = node.attrs.alt || '';
                if (document.activeElement !== input) input.value = node.attrs.alt || '';
            }
            draw(props.node);

            input.addEventListener('input', function () {
                var pos = at();
                if (pos === null || pos === undefined) return;
                var node = props.editor.state.doc.nodeAt(pos);
                if (!node) return;
                props.editor.view.dispatch(props.editor.state.tr.setNodeMarkup(pos, undefined, { src: node.attrs.src, alt: input.value }));
            });
            input.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); props.editor.commands.focus(); }
            });
            remove.addEventListener('click', function () {
                var pos = at();
                if (pos === null || pos === undefined) return;
                props.editor.chain().focus().command(function (ctx) { ctx.tr.delete(pos, pos + props.node.nodeSize); return true; }).run();
            });

            return {
                dom: dom,
                update: function (node) {
                    if (node.type.name !== 'image') return false;
                    props.node = node;
                    draw(node);
                    return true;
                },
                stopEvent: function (ev) { return bar.contains(ev.target); },
                ignoreMutation: function () { return true; },
            };
        };
    },
}).configure({ inline: false, allowBase64: true });

/**
 * A numbered list as the server stores it: a plain ol. It never reads or writes start or type,
 * so a typed "3. " starts a list at 1, as the stored list would.
 */
var PlainOrderedList = OrderedList.extend({
    addAttributes: function () {
        return { start: { default: 1, parseHTML: function () { return 1; }, renderHTML: function () { return {}; } } };
    },
    addInputRules: function () {
        return [wrappingInputRule({ find: /^(\d+)\.\s$/, type: this.type })];
    },
});

/** h2 to h4, reading h1 as h2 and h5 and h6 as h4, as the server rewrites them. */
var Headings = Heading.extend({
    parseHTML: function () {
        return [1, 2, 3, 4, 5, 6].map(function (n) { return { tag: 'h' + n, attrs: { level: Math.min(4, Math.max(2, n)) } }; });
    },
}).configure({ levels: [2, 3, 4] });

/** No attribute on a cell: the server stores td and th bare, and no cell spans. */
function bareCell(cell) {
    return cell.extend({
        addAttributes: function () {
            var none = function () { return {}; };
            return {
                colspan: { default: 1, renderHTML: none, parseHTML: function () { return 1; } },
                rowspan: { default: 1, renderHTML: none, parseHTML: function () { return 1; } },
                colwidth: { default: null, renderHTML: none, parseHTML: function () { return null; } },
            };
        },
    });
}

/** A table with no style and no colgroup, and Tab that leaves the table at its end. */
var PlainTable = Table.extend({
    renderHTML: function () { return ['table', {}, ['tbody', 0]]; },
    addKeyboardShortcuts: function () {
        var editor = this.editor;
        return {
            Tab: function () { return editor.commands.goToNextCell(); },
            'Shift-Tab': function () { return editor.commands.goToPreviousCell(); },
        };
    },
}).configure({ resizable: false });

/** Mod-k opens the link box, the one shortcut added to Tiptap's own. */
function linkShortcut(open) {
    return Extension.create({
        name: 'linkShortcut',
        addKeyboardShortcuts: function () { return { 'Mod-k': function () { open(); return true; } }; },
    });
}

/* ---------------------------------------------------------------- the editor */

export function mount(textarea) {
    if (textarea.__richText) return textarea.__richText;
    var rules = {};
    try { rules = JSON.parse(textarea.getAttribute('data-rich-text-rules') || '{}') || {}; } catch (e) { rules = {}; }
    var hosts = Array.isArray(rules.embed_hosts) ? rules.embed_hosts : [];
    var schemes = Array.isArray(rules.link_schemes) ? rules.link_schemes : ['http', 'https', 'mailto', 'tel'];
    var form = textarea.form;
    var field = textarea.closest('.field') || textarea.parentNode;
    var label = field.querySelector('label[for="' + textarea.id + '"]');
    // Whether the field still holds what the page loaded with. Text typed into the plain textarea
    // before the editor arrived is an edit: the editor starts from it and the form stays dirty.
    var pristine = textarea.value === textarea.defaultValue;
    var locked = textarea.disabled || textarea.readOnly || textarea.matches(':disabled');
    // The media library's settings are on the page only when the admin may open it.
    var mediaOnPage = libraryOnPage();

    /* -- the frame */
    var root = el('div', 'rte');
    var notice = el('p', 'rte__notice');
    notice.id = nextId('rte-notice');
    notice.setAttribute('role', 'status');
    notice.innerHTML = icon('alert');
    notice.appendChild(document.createTextNode(LOAD_NOTICE));
    notice.hidden = true;
    var box = el('div', 'rte__box');
    var bar = el('div', 'rte__bar');
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', (label ? label.textContent.trim() : 'Description') + ' formatting');
    var pops = el('div', 'rte__pops');
    var surface = el('div', 'rte__surface');
    var message = el('p', 'rte__msg');
    message.setAttribute('role', 'status');
    message.hidden = true;
    box.appendChild(bar);
    box.appendChild(pops);
    box.appendChild(surface);
    root.appendChild(box);
    root.appendChild(notice);
    root.appendChild(message);

    if (label && !label.id) label.id = nextId('rte-label');
    var docAttrs = { class: 'rte__doc', role: 'textbox', 'aria-multiline': 'true' };
    if (label) docAttrs['aria-labelledby'] = label.id;
    if (textarea.getAttribute('aria-invalid') === 'true') {
        docAttrs['aria-invalid'] = 'true';
        box.classList.add('is-invalid');
    }
    if (textarea.getAttribute('aria-describedby')) docAttrs['aria-describedby'] = textarea.getAttribute('aria-describedby');

    function say(text) {
        message.textContent = text;
        message.hidden = text === '';
    }

    /* -- pasted and dropped picture files: stored by the server, so they go in as data: URIs */
    var PASTABLE = ['image/png', 'image/jpeg', 'image/webp'];
    function insertFiles(view, files, pos) {
        var list = Array.prototype.slice.call(files || []).filter(function (f) { return /^image\//.test(f.type); });
        if (!list.length) return false;
        var ok = list.filter(function (f) { return PASTABLE.indexOf(f.type) !== -1; });
        say(ok.length === list.length ? '' : 'Only PNG, JPEG and WebP pictures can be pasted. Add others from the media library.');
        ok.forEach(function (file) {
            var reader = new FileReader();
            reader.onload = function () {
                var node = view.state.schema.nodes.image.create({ src: String(reader.result), alt: altFromName(file.name) });
                var tr = typeof pos === 'number' ? view.state.tr.insert(Math.min(pos, view.state.doc.content.size), node) : view.state.tr.replaceSelectionWith(node);
                view.dispatch(tr.scrollIntoView());
            };
            reader.onerror = function () { say('That picture could not be read.'); };
            reader.readAsDataURL(file);
        });
        return true;
    }

    var editor;
    try {
        editor = new Editor({
            element: surface,
            editable: !locked,
            content: plainToHtml(textarea.value),
            extensions: [
                StarterKit.configure({
                    heading: false,
                    code: false,
                    codeBlock: false,
                    horizontalRule: false,
                    strike: false,
                    orderedList: false,
                }),
                PlainOrderedList,
                Headings,
                Underline,
                Link.extend({
                    inclusive: function () { return false; },
                    // href alone: a pasted link's target, rel or class is never read, so never written.
                    addAttributes: function () {
                        return { href: { default: null, parseHTML: function (a) { return a.getAttribute('href'); } } };
                    },
                }).configure({
                    openOnClick: false,
                    autolink: true,
                    linkOnPaste: true,
                    defaultProtocol: 'https',
                    protocols: [],
                    HTMLAttributes: { target: null, rel: null, class: null },
                    isAllowedUri: function (url) { return hrefAllowed(url, schemes); },
                    shouldAutoLink: function (url) { return /^(https?:\/\/|www\.)/i.test(url) || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(url); },
                }),
                Picture,
                PlainTable,
                TableRow,
                bareCell(TableHeader),
                bareCell(TableCell),
                createEmbed({ hosts: hosts, icon: icon }),
                linkShortcut(function () { openLink(); }),
            ],
            editorProps: {
                attributes: docAttrs,
                handlePaste: function (view, ev) {
                    var data = ev.clipboardData;
                    if (!data || data.getData('text/html')) return false;
                    if (insertFiles(view, data.files)) { ev.preventDefault(); return true; }
                    return false;
                },
                handleDrop: function (view, ev, slice, moved) {
                    if (moved || !ev.dataTransfer || !ev.dataTransfer.files.length) return false;
                    var at = view.posAtCoords({ left: ev.clientX, top: ev.clientY });
                    if (insertFiles(view, ev.dataTransfer.files, at ? at.pos : undefined)) { ev.preventDefault(); return true; }
                    return false;
                },
            },
        });
    } catch (e) {
        root.remove();
        return null;
    }

    /** The HTML the form posts: empty for an empty editor, and the embed's flag written bare. */
    function serialize() {
        var doc = editor.state.doc;
        if (doc.childCount === 1 && doc.firstChild.type.name === 'paragraph' && doc.firstChild.content.size === 0) return '';
        return editor.getHTML()
            .replace(/(<iframe\b[^>]*?) allowfullscreen=""/g, '$1 allowfullscreen')
            .replace(/&nbsp;/g, ' ');
    }

    function write() {
        var html = serialize();
        if (html === textarea.value) return;
        textarea.value = html;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /* -- the toolbar */
    var tools = [];
    function tool(opts) {
        var b = el('button', 'rte__tool');
        b.type = 'button';
        b.tabIndex = -1;
        b.setAttribute('aria-label', opts.label);
        var tip = opts.label;
        if (opts.keys) {
            var k = keys(opts.keys);
            tip += ' (' + k.shown + ')';
            b.setAttribute('aria-keyshortcuts', k.aria);
        }
        b.setAttribute('data-tip', tip);
        if (opts.icon) b.innerHTML = icon(opts.icon);
        if (opts.pressed) b.setAttribute('aria-pressed', 'false');
        if (opts.run) b.addEventListener('click', function () { if (b.getAttribute('aria-disabled') !== 'true') opts.run(); });
        b.addEventListener('mousedown', function (ev) { if (opts.keepFocus !== false) ev.preventDefault(); });
        tools.push({ button: b, opts: opts });
        return b;
    }
    function sep() { var s = el('span', 'rte__sep'); s.setAttribute('aria-hidden', 'true'); return s; }
    function group(children) {
        var g = el('div', 'rte__group');
        children.forEach(function (c) { if (c) g.appendChild(c); });
        return g;
    }
    function chain() { return editor.chain().focus(); }

    /** Inserts blocks (pictures, a video) and leaves the cursor after them, on a new line at the end. */
    function insertBlocks(content) {
        return chain().insertContent(content).command(function (ctx) {
            var tr = ctx.tr;
            var pos = tr.selection.to;
            var $pos = tr.doc.resolve(pos);
            if ($pos.depth === 0 && !$pos.nodeAfter) {
                tr.insert(pos, ctx.state.schema.nodes.paragraph.create());
                tr.setSelection(TextSelection.create(tr.doc, pos + 1));
            } else {
                tr.setSelection(Selection.near($pos, 1));
            }
            return true;
        }).run();
    }

    /* text style: a menu of paragraph and headings */
    var STYLES = [
        { name: 'Paragraph', level: 0, keys: ['Mod', 'Alt', '0'] },
        { name: 'Heading 2', level: 2, keys: ['Mod', 'Alt', '2'] },
        { name: 'Heading 3', level: 3, keys: ['Mod', 'Alt', '3'] },
        { name: 'Heading 4', level: 4, keys: ['Mod', 'Alt', '4'] },
    ];
    function menuTool(name, iconName, items) {
        var wrap = el('div', 'menu-wrap rte__menu');
        var menuId = nextId('rte-menu');
        var b = tool({ label: name, icon: iconName });
        b.classList.add('rte__tool--menu');
        b.setAttribute('aria-haspopup', 'menu');
        b.setAttribute('aria-expanded', 'false');
        b.setAttribute('aria-controls', menuId);
        b.setAttribute('data-menu', '');
        b.removeAttribute('data-tip');
        var text = el('span', 'rte__tool-text', name);
        b.appendChild(text);
        b.insertAdjacentHTML('beforeend', icon('chevron').replace('class="icon"', 'class="icon rte__chev"'));
        var menu = el('div', 'menu');
        menu.id = menuId;
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', name);
        menu.hidden = true;
        items.forEach(function (item) {
            if (item.sep) { var hr = el('hr', 'menu__sep'); hr.setAttribute('role', 'separator'); menu.appendChild(hr); return; }
            var mi = el('button', 'menu__item' + (item.cls ? ' ' + item.cls : ''));
            mi.type = 'button';
            mi.setAttribute('role', item.radio ? 'menuitemradio' : 'menuitem');
            if (item.radio) {
                var mark = el('span', 'rte__mi-check');
                mark.innerHTML = icon('check');
                mi.appendChild(mark);
            }
            var t = el('span', 'rte__mi-text', item.name);
            mi.appendChild(t);
            if (item.keys) {
                var k = keys(item.keys);
                mi.appendChild(el('span', 'rte__mi-keys', k.shown));
                mi.setAttribute('aria-keyshortcuts', k.aria);
            }
            mi.addEventListener('click', function () {
                if (mi.getAttribute('aria-disabled') === 'true') return;
                item.run();
            });
            item.button = mi;
            menu.appendChild(mi);
        });
        wrap.appendChild(b);
        wrap.appendChild(menu);
        // Opened and placed by the admin menus (data-menu).
        return { wrap: wrap, button: b, text: text, items: items };
    }

    var styleMenu = menuTool('Text style', null, STYLES.map(function (s) {
        return {
            name: s.name, keys: s.keys, radio: true, cls: s.level ? 'rte__mi--h' + s.level : '',
            run: function () { s.level ? chain().setHeading({ level: s.level }).run() : chain().setParagraph().run(); },
            active: function () { return s.level ? editor.isActive('heading', { level: s.level }) : editor.isActive('paragraph'); },
        };
    }));
    styleMenu.button.classList.add('rte__tool--style');

    var tableMenu = menuTool('Table', 'table', [
        { name: 'Insert table', run: function () { chain().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run(); }, can: function () { return !editor.isActive('table') && editor.can().insertTable({ rows: 3, cols: 3, withHeaderRow: true }); } },
        { sep: true },
        { name: 'Add row below', run: function () { chain().addRowAfter().run(); }, can: function () { return editor.can().addRowAfter(); } },
        { name: 'Add column right', run: function () { chain().addColumnAfter().run(); }, can: function () { return editor.can().addColumnAfter(); } },
        { name: 'Remove row', run: function () { chain().deleteRow().run(); }, can: function () { return editor.can().deleteRow(); } },
        { name: 'Remove column', run: function () { chain().deleteColumn().run(); }, can: function () { return editor.can().deleteColumn(); } },
        { sep: true },
        { name: 'Delete table', cls: 'menu__item--bad', run: function () { chain().deleteTable().run(); }, can: function () { return editor.can().deleteTable(); } },
    ]);
    tableMenu.text.classList.add('sr-only');

    var linkButton = tool({ label: 'Link', icon: 'link', keys: ['Mod', 'K'], pressed: true, run: function () { openLink(); } });

    var pictureButton = null;
    if (mediaOnPage) {
        pictureButton = tool({ label: 'Picture from the media library', icon: 'image', keepFocus: false, run: function () { openPicture(); } });
        pictureButton.setAttribute('aria-haspopup', 'dialog');
        holdUntilReady(pictureButton);
    }

    /* One picture from the library, put in as its absolute address (pictures in a description are not tracked). */
    function openPicture() {
        withMedia(function (media) {
            media.open({
                mode: 'single',
                title: 'Choose a picture',
                where: ['In the description'],
                opener: pictureButton,
                onChoose: function (items) {
                    var usable = items.filter(function (i) { return i.url; });
                    say(usable.length === items.length ? '' : 'A picture without a public address was left out.');
                    var nodes = usable.map(function (i) {
                        return { type: 'image', attrs: { src: new URL(i.url, window.location.href).href, alt: altFromName(i.name || i.path) } };
                    });
                    // The library hands focus back to this button as it closes; the editor takes it after.
                    window.setTimeout(function () { if (nodes.length) insertBlocks(nodes); else editor.commands.focus(); }, 0);
                },
            });
        });
    }

    var videoButton = hosts.length ? tool({ label: 'YouTube video', icon: 'video', run: function () { openVideo(); } }) : null;

    var bold = tool({ label: 'Bold', icon: 'bold', keys: ['Mod', 'B'], pressed: true, mark: 'bold', run: function () { chain().toggleBold().run(); } });
    var italic = tool({ label: 'Italic', icon: 'italic', keys: ['Mod', 'I'], pressed: true, mark: 'italic', run: function () { chain().toggleItalic().run(); } });
    var under = tool({ label: 'Underline', icon: 'underline', keys: ['Mod', 'U'], pressed: true, mark: 'underline', run: function () { chain().toggleUnderline().run(); } });
    var bullets = tool({ label: 'Bulleted list', icon: 'bullets', keys: ['Mod', 'Shift', '8'], pressed: true, mark: 'bulletList', run: function () { chain().toggleBulletList().run(); } });
    var numbers = tool({ label: 'Numbered list', icon: 'numbers', keys: ['Mod', 'Shift', '7'], pressed: true, mark: 'orderedList', run: function () { chain().toggleOrderedList().run(); } });
    var quote = tool({ label: 'Quote', icon: 'quote', keys: ['Mod', 'Shift', 'B'], pressed: true, mark: 'blockquote', run: function () { chain().toggleBlockquote().run(); } });
    var undo = tool({ label: 'Undo', icon: 'undo', keys: ['Mod', 'Z'], run: function () { chain().undo().run(); } });
    var redo = tool({ label: 'Redo', icon: 'redo', keys: ['Mod', 'Shift', 'Z'], run: function () { chain().redo().run(); } });

    bar.appendChild(group([styleMenu.wrap]));
    bar.appendChild(sep());
    bar.appendChild(group([bold, italic, under]));
    bar.appendChild(sep());
    bar.appendChild(group([bullets, numbers, quote]));
    bar.appendChild(sep());
    bar.appendChild(group([linkButton, pictureButton, videoButton, tableMenu.wrap]));
    bar.appendChild(sep());
    bar.appendChild(group([undo, redo]));

    /* roving tabindex: one stop for the toolbar, arrows move inside it */
    var current = 0;
    function live() { return Array.prototype.slice.call(bar.querySelectorAll('.rte__tool')).filter(function (b) { return !b.hidden; }); }
    function rove(index, focus) {
        var list = live();
        if (!list.length) return;
        current = (index + list.length) % list.length;
        list.forEach(function (b, i) { b.tabIndex = i === current ? 0 : -1; });
        if (focus) list[current].focus();
    }
    bar.addEventListener('keydown', function (ev) {
        if (ev.target.closest('.menu')) return;
        var list = live();
        var i = list.indexOf(ev.target);
        if (i === -1) return;
        if (ev.key === 'ArrowRight') { ev.preventDefault(); rove(i + 1, true); }
        else if (ev.key === 'ArrowLeft') { ev.preventDefault(); rove(i - 1, true); }
        else if (ev.key === 'Home') { ev.preventDefault(); rove(0, true); }
        else if (ev.key === 'End') { ev.preventDefault(); rove(list.length - 1, true); }
        else if (ev.key === 'ArrowDown' && ev.target.hasAttribute('data-menu') && ev.target.getAttribute('aria-expanded') !== 'true') { ev.preventDefault(); ev.target.click(); }
    });
    bar.addEventListener('focusin', function (ev) {
        var i = live().indexOf(ev.target);
        if (i !== -1) rove(i, false);
    });
    // A menu item that ran a command gives the editor back its focus.
    bar.addEventListener('click', function (ev) {
        var item = ev.target.closest('.menu__item');
        if (item && item.getAttribute('aria-disabled') !== 'true') window.setTimeout(function () { editor.commands.focus(); }, 0);
    });
    rove(0, false);

    /* -- the popovers: the link box and the video box */
    var openPop = null;
    function popover(opts) {
        var pop = el('div', 'rte__pop');
        pop.setAttribute('role', 'group');
        pop.setAttribute('aria-label', opts.title);
        pop.hidden = true;
        var inputId = nextId('rte-pop');
        var errorId = inputId + '-error';
        var f = el('div', 'field');
        var l = el('label', 'label', opts.label);
        l.htmlFor = inputId;
        var input = el('input', 'input');
        input.type = 'text';
        input.id = inputId;
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('inputmode', 'url');
        var error = el('p', 'field__error');
        error.id = errorId;
        error.hidden = true;
        f.appendChild(l);
        f.appendChild(input);
        f.appendChild(error);
        var acts = el('div', 'btns rte__pop-acts');
        var remove = null;
        if (opts.removeLabel) {
            remove = el('button', 'btn btn--secondary btn--row rte__pop-remove', opts.removeLabel);
            remove.type = 'button';
            remove.addEventListener('click', function () { opts.remove(); close(true); });
            acts.appendChild(remove);
        }
        var cancel = el('button', 'btn btn--secondary btn--row', 'Cancel');
        cancel.type = 'button';
        var ok = el('button', 'btn btn--primary btn--row', opts.okLabel);
        ok.type = 'button';
        acts.appendChild(cancel);
        acts.appendChild(ok);
        pop.appendChild(f);
        pop.appendChild(acts);
        pops.appendChild(pop);

        function fail(text) {
            error.innerHTML = icon('alert');
            error.appendChild(document.createTextNode(text));
            error.hidden = false;
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', errorId);
            input.focus();
        }
        function clear() {
            error.hidden = true;
            error.textContent = '';
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
        function submit() {
            var result = opts.apply(input.value);
            if (result && result.error) { fail(result.error); return; }
            close(true);
        }
        function close(toEditor) {
            if (pop.hidden) return;
            pop.hidden = true;
            clear();
            openPop = null;
            if (toEditor) editor.commands.focus();
            else if (opts.opener) opts.opener.focus();
        }
        function open(value, editing) {
            if (openPop && openPop !== api) openPop.close(false);
            clear();
            input.value = value || '';
            if (remove) remove.hidden = !editing;
            ok.textContent = editing ? opts.saveLabel || opts.okLabel : opts.okLabel;
            pop.hidden = false;
            if (opts.opener) {
                var left = opts.opener.getBoundingClientRect().left - box.getBoundingClientRect().left;
                pop.style.setProperty('--rte-pop-left', Math.max(0, Math.min(left, box.clientWidth - pop.offsetWidth)) + 'px');
            }
            openPop = api;
            input.focus();
            input.select();
        }

        input.addEventListener('input', clear);
        input.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); submit(); } });
        pop.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); close(true); } });
        cancel.addEventListener('click', function () { close(true); });
        ok.addEventListener('click', submit);
        var api = { pop: pop, open: open, close: close, input: input };
        return api;
    }

    var linkPop = popover({
        title: 'Link', label: 'Link address', okLabel: 'Add link', saveLabel: 'Save link', removeLabel: 'Remove link', opener: linkButton,
        apply: function (value) {
            var result = linkHref(value, schemes);
            if (result.error) return result;
            if (editor.isActive('link')) chain().extendMarkRange('link').setLink({ href: result.href }).run();
            else if (editor.state.selection.empty) {
                chain().insertContent({ type: 'text', text: value.trim(), marks: [{ type: 'link', attrs: { href: result.href } }] }).run();
            } else chain().setLink({ href: result.href }).run();
            return null;
        },
        remove: function () { chain().extendMarkRange('link').unsetLink().run(); },
    });
    linkPop.input.setAttribute('placeholder', '');
    function openLink() {
        if (locked) return;
        var editing = editor.isActive('link');
        linkPop.open(editing ? editor.getAttributes('link').href : '', editing);
    }

    var videoPop = videoButton ? popover({
        title: 'YouTube video', label: 'YouTube address', okLabel: 'Add video', opener: videoButton,
        apply: function (value) {
            var result = youtubeId(value);
            if (result.error) return result;
            if (!insertBlocks({ type: 'youtubeEmbed', attrs: { id: result.id, host: embedHost(hosts), title: 'YouTube video' } })) return { error: 'The video could not be added here. Put the cursor on an empty line and try again.' };
            return null;
        },
    }) : null;
    function openVideo() { if (videoPop && !locked) videoPop.open('', false); }

    // A press outside an open box closes it, leaving focus where the press put it.
    document.addEventListener('mousedown', function (ev) {
        if (!openPop || openPop.pop.contains(ev.target)) return;
        var opener = ev.target.closest('.rte__tool');
        if (opener && (opener === linkButton || opener === videoButton)) return;
        openPop.pop.hidden = true;
        openPop = null;
    });

    /* -- state: pressed tools, the style name, what can run */
    function sync() {
        tools.forEach(function (t) {
            if (t.opts.mark) t.button.setAttribute('aria-pressed', editor.isActive(t.opts.mark) ? 'true' : 'false');
        });
        linkButton.setAttribute('aria-pressed', editor.isActive('link') ? 'true' : 'false');
        var style = STYLES[0].name;
        styleMenu.items.forEach(function (item, i) {
            var on = item.active();
            if (on) style = STYLES[i].name;
            item.button.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        styleMenu.text.textContent = style;
        styleMenu.button.setAttribute('aria-label', 'Text style: ' + style);
        tableMenu.items.forEach(function (item) {
            if (item.sep) return;
            item.button.setAttribute('aria-disabled', item.can() ? 'false' : 'true');
        });
        tableMenu.button.classList.toggle('is-active', editor.isActive('table'));
        undo.setAttribute('aria-disabled', editor.can().undo() ? 'false' : 'true');
        redo.setAttribute('aria-disabled', editor.can().redo() ? 'false' : 'true');
    }
    editor.on('transaction', sync);
    editor.on('update', write);
    editor.on('focus', function () { box.classList.add('is-focused'); });
    editor.on('blur', function () { box.classList.remove('is-focused'); });

    /* -- in place of the textarea */
    var loaded = textarea.value;
    try {
        var first = serialize();
        // The server's own answer (rendered on the field) or the editor's: either one shows the notice.
        if (textarea.hasAttribute('data-rich-text-loses') || wouldLose(plainToHtml(loaded), first, hosts)) {
            notice.hidden = false;
            var described = editor.view.dom.getAttribute('aria-describedby');
            editor.view.dom.setAttribute('aria-describedby', (described ? described + ' ' : '') + notice.id);
        }
        if (locked) { bar.hidden = true; box.classList.add('is-locked'); }
        sync();
        textarea.parentNode.insertBefore(root, textarea);
        textarea.hidden = true;
        textarea.value = first;
    } catch (e) {
        // Nothing of the editor stays: the textarea is back as it was loaded.
        editor.destroy();
        root.remove();
        textarea.value = loaded;
        textarea.hidden = false;
        throw e;
    }
    if (label) label.addEventListener('click', function (ev) { ev.preventDefault(); editor.commands.focus(); });

    // The form takes the editor's first save as this field's loaded value, so opening a page changes nothing.
    if (form) {
        if (pristine) form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: textarea.name } }));
        // Discard beside the fields puts the textarea back; the editor follows and the form rechecks.
        form.addEventListener('reset', function () {
            window.setTimeout(function () {
                editor.commands.setContent(plainToHtml(textarea.value), false);
                textarea.value = serialize();
                // Back at the loaded value: its normalized form is the loaded value now, and the form rechecks.
                form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: textarea.name } }));
            }, 0);
        });
    }

    var api = { editor: editor, root: root, textarea: textarea, serialize: serialize, notice: notice };
    textarea.__richText = api;
    return api;
}
