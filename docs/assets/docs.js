(() => {
    const home = 'README.md';
    const site = new URL('./', window.location.href);
    const repository = 'https://github.com/AlejandroEH56/micro.desacad/blob/develop/';
    const navigation = document.querySelector('#document-nav');
    const article = document.querySelector('#document');
    const outline = document.querySelector('#page-outline');
    const menu = document.querySelector('.menu-button');
    const sections = new Map([
        ['diagnostico', 'Diagnóstico'],
        ['pruebas', 'Pruebas'],
        ['remediacion', 'Remediación'],
    ]);

    const documentPath = /^(?:[\p{L}\p{N}_-]+\/)*[\p{L}\p{N}_-]+\.md$/u;

    function pageUrl(path, hash = '') {
        const url = new URL(site);
        if (path !== home) {
            url.searchParams.set('doc', path);
        }
        url.hash = hash;
        return url.href;
    }

    function markdownHref(href, source) {
        if (href.startsWith('#') || /^(?:[a-z][a-z\d+.-]*:|\/\/)/i.test(href)) {
            return href;
        }

        // Resuelve el enlace como si el archivo estuviera en el árbol del repositorio.
        const base = new URL(`/docs/${source}`, site.origin);
        const { pathname, hash, search } = new URL(href, base);
        if (pathname.startsWith('/docs/')) {
            const relative = decodeURIComponent(pathname.slice('/docs/'.length));
            if (documentPath.test(relative)) {
                return pageUrl(relative, hash);
            }
            return new URL(pathname.slice('/docs/'.length) + search + hash, site).href;
        }

        return new URL(pathname.slice(1) + search + hash, repository).href;
    }

    function renderMarkdown(markdown, text, source) {
        const template = document.createElement('template');
        template.innerHTML = markdown.render(text);
        for (const link of template.content.querySelectorAll('a[href]')) {
            link.href = markdownHref(link.getAttribute('href'), source);
        }
        return template.content;
    }

    async function fetchDocument(path) {
        const response = await fetch(new URL(path, site), { mode: 'same-origin', cache: 'no-cache' });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        return response.text();
    }

    function createLink(title, href) {
        const link = document.createElement('a');
        link.textContent = title;
        link.href = href;
        return link;
    }

    function renderNavigation(index, selected) {
        const pages = new Map();
        for (const link of index.querySelectorAll('a[href]')) {
            const url = new URL(link.href);
            const path = url.searchParams.get('doc');
            if (url.origin === site.origin && url.pathname === site.pathname && path && !pages.has(path)) {
                pages.set(path, link.textContent.trim());
            }
        }

        const groups = new Map([[null, [[home, 'Inicio']]]]);
        for (const [path, title] of pages) {
            const directory = path.includes('/') ? path.split('/')[0] : null;
            if (!groups.has(directory)) {
                groups.set(directory, []);
            }
            groups.get(directory).push([path, title]);
        }

        for (const [directory, items] of groups) {
            if (directory) {
                const heading = document.createElement('h2');
                heading.textContent = sections.get(directory) ?? directory;
                navigation.append(heading);
            }
            const list = document.createElement('ul');
            for (const [path, title] of items) {
                const item = document.createElement('li');
                const link = createLink(title, pageUrl(path));
                if (path === selected) {
                    link.setAttribute('aria-current', 'page');
                }
                item.append(link);
                list.append(item);
            }
            navigation.append(list);
        }
    }

    function prepareArticle(content) {
        const usedIds = new Set(['content', 'document', 'document-nav', 'document-title', 'page-outline']);
        for (const heading of content.querySelectorAll('h1, h2, h3, h4, h5, h6')) {
            const slug = heading.textContent.trim().toLowerCase()
                .replace(/[^\p{L}\p{N}\p{M}_\-\s]/gu, '').replace(/\s/g, '-') || 'seccion';
            let id = slug;
            for (let suffix = 1; usedIds.has(id); suffix++) {
                id = `${slug}-${suffix}`;
            }
            heading.id = id;
            usedIds.add(id);
        }
        for (const table of content.querySelectorAll('table')) {
            const container = document.createElement('div');
            container.className = 'table-scroll';
            container.tabIndex = 0;
            container.setAttribute('role', 'region');
            container.setAttribute('aria-label', 'Tabla');
            table.replaceWith(container);
            container.append(table);
        }
    }

    function showDocument(content) {
        prepareArticle(content);
        const title = content.querySelector('h1');
        if (title) {
            article.setAttribute('aria-labelledby', title.id);
            document.title = `${title.textContent} · Micro desacad`;
        }

        const headings = [...content.querySelectorAll('h2')];
        if (headings.length > 1) {
            const label = document.createElement('h2');
            label.textContent = 'En esta página';
            const list = document.createElement('ul');
            for (const heading of headings) {
                const item = document.createElement('li');
                item.append(createLink(heading.textContent, `#${heading.id}`));
                list.append(item);
            }
            outline.append(label, list);
            outline.hidden = false;
        }
        article.replaceChildren(content);

        if (window.location.hash) {
            try {
                const id = decodeURIComponent(window.location.hash.slice(1));
                document.getElementById(id)?.scrollIntoView();
            } catch (error) {
                if (!(error instanceof URIError)) {
                    throw error;
                }
            }
        }
    }

    function showError() {
        const title = document.createElement('h1');
        title.id = 'document-title';
        title.textContent = 'Documento no disponible';
        document.title = 'Documento no disponible · Micro desacad';
        article.setAttribute('aria-labelledby', title.id);
        const help = document.createElement('p');
        help.textContent = 'Comprueba la dirección o vuelve al índice de documentación.';
        article.replaceChildren(title, help, createLink('Ir al índice', pageUrl(home)));
    }

    menu.addEventListener('click', () => {
        const expanded = menu.getAttribute('aria-expanded') === 'true';
        menu.setAttribute('aria-expanded', String(!expanded));
        navigation.closest('.sidebar').classList.toggle('is-open', !expanded);
    });

    async function load() {
        const markdown = new window.markdownit({ html: false, linkify: false });
        const selected = new URLSearchParams(window.location.search).get('doc') || home;
        const index = renderMarkdown(markdown, await fetchDocument(home), home);
        renderNavigation(index, selected);
        menu.hidden = false;
        if (!documentPath.test(selected)) {
            showError();
            return;
        }

        const content = selected === home
            ? index
            : renderMarkdown(markdown, await fetchDocument(selected), selected);
        showDocument(content);
    }

    load().catch(showError);
})();
