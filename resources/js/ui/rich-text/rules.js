/*
 * The description editor's copy of the server's rules, as plain functions with no editor in
 * them: the YouTube address reader, the link check, and the load-time comparison that tells
 * whether opening a description would lose part of it. The server stays the only gate; these
 * only keep the editor from offering what the server would take out.
 */

export var VIDEO_ID = /^[A-Za-z0-9_-]{11}$/;

var YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

/**
 * The video id in a YouTube address: watch, youtu.be, shorts, live, embed and v links, with or
 * without the scheme, or a bare 11-character id. Returns { id } or { error } with a plain
 * message for the person typing it.
 */
export function youtubeId(value) {
    var text = String(value || '').trim();
    if (text === '') return { error: 'Enter the address of a YouTube video.' };
    if (VIDEO_ID.test(text)) return { id: text };

    var url;
    try {
        url = new URL(/^[a-z][a-z0-9+.-]*:/i.test(text) ? text : 'https://' + text.replace(/^\/\//, ''));
    } catch (e) {
        return { error: 'That is not a web address. Paste the link to a YouTube video.' };
    }
    if (url.protocol !== 'https:' && url.protocol !== 'http:') return { error: 'Only YouTube videos can be added here.' };

    var host = url.hostname.toLowerCase();
    var parts = url.pathname.split('/').filter(Boolean);
    var id = null;
    if (host === 'youtu.be' || host === 'www.youtu.be') {
        id = parts[0] || null;
    } else if (YOUTUBE_HOSTS.indexOf(host) !== -1) {
        if (parts[0] === 'watch') id = url.searchParams.get('v');
        else if (['shorts', 'embed', 'live', 'v', 'e'].indexOf(parts[0]) !== -1) id = parts[1] || null;
    } else {
        return { error: 'Only YouTube videos can be added here.' };
    }

    return id !== null && VIDEO_ID.test(id) ? { id: id } : { error: 'That YouTube address does not name a video.' };
}

/** The host a new embed is written with: the privacy-enhanced one when the server allows it. */
export function embedHost(hosts) {
    var list = (hosts || []).map(function (h) { return String(h).toLowerCase(); });
    if (list.indexOf('www.youtube-nocookie.com') !== -1) return 'www.youtube-nocookie.com';
    return list[0] || null;
}

/** An embed's src the server keeps: https or protocol-relative, an allowed host, /embed/ and an id. */
export function embedFromSrc(src, hosts) {
    var match = /^(?:https?:)?\/\/([^/?#\\]+)\/embed\/([A-Za-z0-9_-]{11})(?:[?#].*)?$/i.exec(String(src || '').trim());
    if (!match) return null;
    var host = match[1].toLowerCase();
    var allowed = (hosts || []).map(function (h) { return String(h).toLowerCase(); });
    return allowed.indexOf(host) !== -1 ? { host: host, id: match[2] } : null;
}

/** Whether the server keeps this href: an allowed scheme, or a path on the site that is not //. */
export function hrefAllowed(href, schemes) {
    var text = String(href || '').trim();
    if (text === '' || /^[/\\]{2}/.test(text) || /[\u0000-\u001f]/.test(text)) return false;
    var scheme = /^([a-z][a-z0-9+.-]*):/i.exec(text);
    if (!scheme) return true;
    return (schemes || []).indexOf(scheme[1].toLowerCase()) !== -1;
}

/**
 * What a person typed into the link box, as the href to store, or { error }. A bare domain gets
 * https, an email address gets mailto; a path on the site must start with one slash.
 */
export function linkHref(value, schemes) {
    var text = String(value || '').trim();
    var help = 'Enter a web address (https://...), an email address, a phone number as tel:..., or a page on this site starting with /.';
    if (text === '') return { error: 'Enter the address to link to.' };
    if (/\s/.test(text)) return { error: help };
    if (/^[^@\s/:]+@[^@\s/]+\.[^@\s/]+$/.test(text)) text = 'mailto:' + text;
    else if (/^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}(:\d+)?([/?#]|$)/i.test(text) && !/^[a-z][a-z0-9+.-]*:/i.test(text)) text = 'https://' + text;
    if (/^[/\\]{2}/.test(text)) return { error: 'A link to another site needs its full address, starting with https://.' };
    var scheme = /^([a-z][a-z0-9+.-]*):/i.exec(text);
    if (!scheme && text.charAt(0) !== '/') return { error: help };
    if (!hrefAllowed(text, schemes)) return { error: help };
    return { href: text };
}

/** A file name as alt text: no extension, no separators. */
export function altFromName(name) {
    var base = String(name || '').split('/').pop().replace(/\.[a-z0-9]{2,5}$/i, '');
    var words = base.replace(/[-_.]+/g, ' ').replace(/\s+/g, ' ').trim();
    return /^(image|img|picture|photo|screenshot|untitled)( \d+)?$/i.test(words) ? '' : words;
}

/**
 * Plain text with no tags, as an older description might be: blank lines become paragraphs and
 * single line breaks become br, so opening it keeps its lines. HTML is returned as it is.
 */
export function plainToHtml(value) {
    var text = String(value || '');
    if (text.trim() === '' || /<[a-z!/][^>]*>/i.test(text)) return text;
    var esc = function (s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
    return text.replace(/\r\n?/g, '\n').trim().split(/\n\s*\n/).map(function (block) {
        return '<p>' + esc(block.trim()).replace(/\n/g, '<br>') + '</p>';
    }).join('');
}

/*
 * The load check. Each description is read into a list of what a reader would see: every word,
 * every element the editor keeps (under one name per kind), and every address and alt text. The
 * editor's first save of the loaded HTML must hold everything the loaded HTML held; extra
 * paragraph wrappers, whitespace and attribute order never count.
 */
var SAME = { b: 'strong', i: 'em', h1: 'h2', h5: 'h4', h6: 'h4', thead: 'tbody', tfoot: 'tbody' };
var KEPT = ['h2', 'h3', 'h4', 'strong', 'em', 'u', 'ul', 'ol', 'li', 'blockquote', 'table', 'tr', 'th', 'td', 'a', 'img'];
var MARKS = ['strong', 'em', 'u', 'a'];
var IGNORED = ['p', 'div', 'br', 'tbody', 'colgroup', 'col', 'html', 'head', 'body'];
var QUIET_ATTRS = { a: ['href', 'target', 'rel'], img: ['src', 'alt'], td: ['colspan', 'rowspan'], th: ['colspan', 'rowspan'] };

function tokens(html, hosts) {
    var doc = new DOMParser().parseFromString('<!DOCTYPE html><body>' + String(html || '') + '</body>', 'text/html');
    var list = [];
    var words = (doc.body.textContent || '').replace(/\s+/g, '');
    (function walk(node) {
        Array.prototype.forEach.call(node.children, function (el) {
            var name = el.localName;
            if (name === 'div' && el.getAttribute('data-embed') === 'youtube') {
                var frame = el.querySelector('iframe');
                var video = frame && el.querySelectorAll('iframe').length === 1 ? embedFromSrc(frame.getAttribute('src'), hosts) : null;
                list.push(video ? 'embed:' + video.id : 'lost:embed');
                if ((el.textContent || '').trim() !== '') list.push('lost:embed-text');
                return;
            }
            if (name === 'iframe') {
                var bare = embedFromSrc(el.getAttribute('src'), hosts);
                list.push(bare ? 'embed:' + bare.id : 'lost:iframe');
                return;
            }
            name = SAME[name] || name;
            // A mark around nothing, or a link with no address, shows nothing to lose.
            var empty = MARKS.indexOf(name) !== -1 && (el.textContent || '').trim() === '' && !el.querySelector('img');
            if (empty || (name === 'a' && !el.hasAttribute('href'))) { walk(el); return; }
            if (KEPT.indexOf(name) !== -1) list.push(name);
            else if (IGNORED.indexOf(name) === -1) list.push('lost:' + name);
            Array.prototype.forEach.call(el.attributes, function (attr) {
                var quiet = QUIET_ATTRS[name] || [];
                if (quiet.indexOf(attr.name) === -1) { list.push('lost:@' + attr.name); return; }
                if ((attr.name === 'colspan' || attr.name === 'rowspan') && attr.value !== '1') list.push('lost:@' + attr.name);
                if (attr.name === 'href' || attr.name === 'src' || attr.name === 'alt') list.push(name + '@' + attr.name + '=' + attr.value.trim());
            });
            walk(el);
        });
    })(doc.body);
    return { words: words, list: list };
}

/** Whether the editor's first save of a loaded description drops anything a reader would see. */
export function wouldLose(loaded, saved, hosts) {
    if (String(loaded || '').trim() === '') return false;
    var before = tokens(loaded, hosts);
    var after = tokens(saved, hosts);
    if (before.words !== after.words) return true;
    var have = {};
    after.list.forEach(function (t) { have[t] = (have[t] || 0) + 1; });
    return before.list.some(function (t) {
        if (t.indexOf('lost:') === 0) return true;
        if (!have[t]) return true;
        have[t] -= 1;
        return false;
    });
}
