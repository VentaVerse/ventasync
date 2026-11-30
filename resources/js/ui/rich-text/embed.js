/*
 * The YouTube embed as one block node, read from and written in the one shape the server
 * stores:
 *   <div data-embed="youtube"><iframe src="https://HOST/embed/ID" title="T" allowfullscreen loading="lazy"></iframe></div>
 * A bare YouTube frame from older content is read as the same node, as the server does. In the
 * editor it is drawn as a placeholder card with the video id and a Remove button; no frame is
 * loaded in the admin.
 */
import { Node, mergeAttributes } from '@tiptap/core';
import { embedFromSrc } from './rules.js';

var DEFAULT_TITLE = 'YouTube video';

export function createEmbed(options) {
    var hosts = options.hosts || [];
    var icon = options.icon;

    function fromFrame(frame) {
        var video = frame ? embedFromSrc(frame.getAttribute('src'), hosts) : null;
        if (!video) return false;
        var title = (frame.getAttribute('title') || '').replace(/\s+/g, ' ').trim().slice(0, 200);
        return { id: video.id, host: video.host, title: title || DEFAULT_TITLE };
    }

    return Node.create({
        name: 'youtubeEmbed',
        group: 'block',
        atom: true,
        draggable: true,
        selectable: true,

        addAttributes: function () {
            // Each attribute is written by renderHTML below, never on its own.
            var none = function () { return {}; };
            return {
                id: { default: null, renderHTML: none },
                host: { default: null, renderHTML: none },
                title: { default: DEFAULT_TITLE, renderHTML: none },
            };
        },

        parseHTML: function () {
            return [
                {
                    tag: 'div[data-embed]',
                    priority: 60,
                    getAttrs: function (el) {
                        var frames = el.querySelectorAll('iframe');
                        return el.getAttribute('data-embed') === 'youtube' && frames.length === 1 ? fromFrame(frames[0]) : false;
                    },
                },
                { tag: 'iframe[src]', priority: 60, getAttrs: fromFrame },
            ];
        },

        renderHTML: function (props) {
            var attrs = props.node.attrs;
            return ['div', { 'data-embed': 'youtube' }, ['iframe', mergeAttributes({
                src: 'https://' + attrs.host + '/embed/' + attrs.id,
                title: attrs.title || DEFAULT_TITLE,
                allowfullscreen: '',
                loading: 'lazy',
            })]];
        },

        addNodeView: function () {
            return function (props) {
                var dom = document.createElement('div');
                dom.className = 'rte-embed';
                dom.contentEditable = 'false';
                var card = document.createElement('div');
                card.className = 'rte-embed__card';
                card.setAttribute('role', 'img');
                var mark = document.createElement('span');
                mark.className = 'rte-embed__mark';
                mark.innerHTML = icon('play');
                var text = document.createElement('span');
                text.className = 'rte-embed__text';
                var name = document.createElement('span');
                name.className = 'rte-embed__name';
                name.textContent = 'YouTube video';
                var id = document.createElement('span');
                id.className = 'rte-embed__id mono';
                text.appendChild(name);
                text.appendChild(id);
                card.appendChild(mark);
                card.appendChild(text);
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'btn btn--secondary btn--row rte-embed__remove';
                remove.textContent = 'Remove';
                remove.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
                remove.addEventListener('click', function () {
                    var pos = typeof props.getPos === 'function' ? props.getPos() : null;
                    if (pos === null || pos === undefined) return;
                    props.editor.chain().focus().command(function (ctx) {
                        ctx.tr.delete(pos, pos + props.node.nodeSize);
                        return true;
                    }).run();
                });
                dom.appendChild(card);
                if (props.editor.isEditable) dom.appendChild(remove);

                function draw(node) {
                    id.textContent = node.attrs.id;
                    card.setAttribute('aria-label', 'YouTube video ' + node.attrs.id);
                    remove.setAttribute('aria-label', 'Remove YouTube video ' + node.attrs.id);
                }
                draw(props.node);

                return {
                    dom: dom,
                    update: function (node) {
                        if (node.type.name !== 'youtubeEmbed') return false;
                        draw(node);
                        return true;
                    },
                    stopEvent: function (ev) { return ev.target === remove; },
                    ignoreMutation: function () { return true; },
                };
            };
        },
    });
}
