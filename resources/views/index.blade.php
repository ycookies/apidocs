<!doctype html>
<html lang="en" data-theme="{{ data_get($config, 'ui.theme', 'light') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="color-scheme" content="{{ data_get($config, 'ui.theme', 'light') }}">
    <title>{{ data_get($config, 'ui.title') ?: (config('app.name') . ' - API Docs') }}</title>

    <script src="https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css">

    <script>
        const originalFetch = window.fetch;

        window.fetch = (url, options) => {
            const CSRF_TOKEN_COOKIE_KEY = "XSRF-TOKEN";
            const CSRF_TOKEN_HEADER_KEY = "X-XSRF-TOKEN";
            const getCookieValue = (key) => {
                const cookie = document.cookie.split(';').find((cookie) => cookie.trim().startsWith(key));
                return cookie?.split("=")[1];
            };

            const updateFetchHeaders = (
                headers,
                headerKey,
                headerValue,
            ) => {
                if (headers instanceof Headers) {
                    headers.set(headerKey, headerValue);
                } else if (Array.isArray(headers)) {
                    headers.push([headerKey, headerValue]);
                } else if (headers) {
                    headers[headerKey] = headerValue;
                }
            };
            const csrfToken = getCookieValue(CSRF_TOKEN_COOKIE_KEY);
            if (csrfToken) {
                const { headers = new Headers() } = options || {};
                updateFetchHeaders(headers, CSRF_TOKEN_HEADER_KEY, decodeURIComponent(csrfToken));
                return originalFetch(url, {
                    ...options,
                    headers,
                });
            }

            return originalFetch(url, options);
        };
    </script>

    <style>
        html, body { margin:0; height:100%; }
        body { background-color: var(--color-canvas); }
        .apidocs-toolbar {
            position: absolute;
            top: 16px;
            right: 24px;
            z-index: 10;
            display: flex;
            width: min(620px, calc(100vw - 48px));
            gap: 8px;
            align-items: flex-start;
            font-family: ui-sans-serif, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .apidocs-toolbar__actions {
            display: flex;
            flex: 0 0 auto;
            gap: 8px;
        }
        .apidocs-toolbar__button,
        .apidocs-toolbar__select {
            box-sizing: border-box;
            height: 40px;
            border: 1px solid rgba(99, 115, 129, 0.28);
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
            color: #1f2937;
            font-size: 13px;
            outline: none;
        }
        .apidocs-toolbar__button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }
        .apidocs-toolbar__select {
            max-width: 180px;
            padding: 0 12px;
        }
        .apidocs-toolbar__button:hover,
        .apidocs-toolbar__select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18), 0 10px 30px rgba(15, 23, 42, 0.12);
        }
        .apidocs-search {
            position: relative;
            flex: 1 1 auto;
            min-width: 180px;
        }
        .apidocs-search__input {
            box-sizing: border-box;
            width: 100%;
            height: 40px;
            border: 1px solid rgba(99, 115, 129, 0.28);
            border-radius: 999px;
            padding: 0 16px;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
            color: #1f2937;
            outline: none;
        }
        .apidocs-search__input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18), 0 10px 30px rgba(15, 23, 42, 0.12);
        }
        .apidocs-search__panel {
            display: none;
            max-height: min(520px, calc(100vh - 86px));
            overflow-y: auto;
            margin-top: 8px;
            border: 1px solid rgba(99, 115, 129, 0.18);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.98);
            box-shadow: 0 20px 48px rgba(15, 23, 42, 0.18);
        }
        .apidocs-search__panel.is-open { display: block; }
        .apidocs-search__item {
            display: block;
            width: 100%;
            border: 0;
            border-bottom: 1px solid rgba(99, 115, 129, 0.12);
            padding: 12px 14px;
            background: transparent;
            color: #111827;
            text-align: left;
            cursor: pointer;
        }
        .apidocs-search__item:hover,
        .apidocs-search__item:focus {
            background: rgba(37, 99, 235, 0.08);
            outline: none;
        }
        .apidocs-search__item:last-child { border-bottom: 0; }
        .apidocs-search__summary {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.35;
        }
        .apidocs-search__method {
            min-width: 48px;
            border-radius: 999px;
            padding: 2px 8px;
            background: #eef2ff;
            color: #1d4ed8;
            font-size: 11px;
            text-align: center;
            text-transform: uppercase;
        }
        .apidocs-search__path {
            margin-top: 4px;
            color: #4b5563;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            word-break: break-all;
        }
        .apidocs-search__tag {
            margin-top: 4px;
            color: #6b7280;
            font-size: 12px;
        }
        .apidocs-search__empty {
            padding: 14px;
            color: #6b7280;
            font-size: 13px;
        }
        [data-theme="dark"] .apidocs-search__input {
            border-color: rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.94);
            color: #f8fafc;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.32);
        }
        [data-theme="dark"] .apidocs-search__panel {
            border-color: rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.98);
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.42);
        }
        [data-theme="dark"] .apidocs-search__item {
            border-bottom-color: rgba(148, 163, 184, 0.14);
            color: #f8fafc;
        }
        [data-theme="dark"] .apidocs-search__item:hover,
        [data-theme="dark"] .apidocs-search__item:focus {
            background: rgba(59, 130, 246, 0.18);
        }
        [data-theme="dark"] .apidocs-search__method {
            background: rgba(59, 130, 246, 0.22);
            color: #bfdbfe;
        }
        [data-theme="dark"] .apidocs-search__path { color: #cbd5e1; }
        [data-theme="dark"] .apidocs-search__tag,
        [data-theme="dark"] .apidocs-search__empty { color: #94a3b8; }
        [data-theme="dark"] .apidocs-toolbar__button,
        [data-theme="dark"] .apidocs-toolbar__select {
            border-color: rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.94);
            color: #f8fafc;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.32);
        }
        @media (max-width: 720px) {
            .apidocs-toolbar {
                top: 10px;
                right: 12px;
                flex-wrap: wrap;
                width: calc(100vw - 24px);
            }
            .apidocs-toolbar__actions {
                width: 100%;
            }
            .apidocs-toolbar__select {
                flex: 1 1 auto;
                max-width: none;
            }
            .apidocs-search__input {
                height: 38px;
            }
        }
        [data-theme="dark"] .token.property { color: rgb(128, 203, 196) !important; }
        [data-theme="dark"] .token.operator { color: rgb(255, 123, 114) !important; }
        [data-theme="dark"] .token.number { color: rgb(247, 140, 108) !important; }
        [data-theme="dark"] .token.string { color: rgb(165, 214, 255) !important; }
        [data-theme="dark"] .token.boolean { color: rgb(121, 192, 255) !important; }
        [data-theme="dark"] .token.punctuation { color: #dbdbdb !important; }
    </style>
</head>
<body style="height: 100vh; overflow-y: hidden">
@if(data_get($config, 'ui.search', true) || data_get($config, 'ui.export_json', true) || data_get($config, 'ui.server_switcher', true))
    <div class="apidocs-toolbar">
        @if(data_get($config, 'ui.search', true))
            <div class="apidocs-search" role="search">
                <input
                    id="apidocs-search-input"
                    class="apidocs-search__input"
                    type="search"
                    placeholder="搜索接口：路径 / 标题 / 分组 / 方法"
                    autocomplete="off"
                    aria-label="搜索接口"
                >
                <div id="apidocs-search-panel" class="apidocs-search__panel" role="listbox"></div>
            </div>
        @endif
        <div class="apidocs-toolbar__actions">
            @if(data_get($config, 'ui.server_switcher', true))
                <select id="apidocs-server-switcher" class="apidocs-toolbar__select" aria-label="切换调试环境"></select>
            @endif
            @if(data_get($config, 'ui.export_json', true))
                <a class="apidocs-toolbar__button" href="{{ $jsonUrl ?? url(ltrim(data_get($config, 'json_path', 'docs/apidocs.json'), '/')) }}" target="_blank" rel="noopener">导出 JSON</a>
            @endif
        </div>
    </div>
@endif
<elements-api
    id="docs"
    tryItCredentialsPolicy="{{ data_get($config, 'ui.try_it_credentials_policy', 'include') }}"
    router="hash"
    @if(data_get($config, 'ui.hide_try_it')) hideTryIt="true" @endif
    @if(data_get($config, 'ui.hide_schemas')) hideSchemas="true" @endif
    @if(data_get($config, 'ui.logo')) logo="{{ data_get($config, 'ui.logo') }}" @endif
    @if(data_get($config, 'ui.layout')) layout="{{ data_get($config, 'ui.layout') }}" @endif
/>
<script>
    (async () => {
        const spec = @json($spec);
        const docs = document.getElementById('docs');
        docs.apiDescriptionDocument = spec;
        window.__apidocsSpec = spec;
    })();
</script>
@if(data_get($config, 'ui.server_switcher', true))
    <script>
        (() => {
            const spec = window.__apidocsSpec;
            const docs = document.getElementById('docs');
            const switcher = document.getElementById('apidocs-server-switcher');

            if (! spec || ! docs || ! switcher || ! Array.isArray(spec.servers) || spec.servers.length < 2) {
                if (switcher) {
                    switcher.style.display = 'none';
                }
                return;
            }

            const labelFor = (server, index) => server.description || server.url || `Server ${index + 1}`;

            switcher.innerHTML = spec.servers.map((server, index) => {
                const label = String(labelFor(server, index))
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');

                return `<option value="${index}">${label}</option>`;
            }).join('');

            switcher.addEventListener('change', () => {
                const selectedIndex = Number(switcher.value);
                const servers = spec.servers.slice();
                const selected = servers.splice(selectedIndex, 1)[0];

                if (! selected) {
                    return;
                }

                const nextSpec = {
                    ...spec,
                    servers: [selected].concat(servers),
                };

                docs.apiDescriptionDocument = nextSpec;
                window.__apidocsSpec = nextSpec;
            });
        })();
    </script>
@endif
@if(data_get($config, 'ui.search', true))
    <script>
        (() => {
            const spec = window.__apidocsSpec;
            const input = document.getElementById('apidocs-search-input');
            const panel = document.getElementById('apidocs-search-panel');
            const docs = document.getElementById('docs');
            const methods = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head', 'trace'];

            if (! input || ! panel || ! spec || ! spec.paths) {
                return;
            }

            const escapeHtml = (value) => String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            const normalize = (value) => String(value || '').toLowerCase();
            const operations = [];

            Object.keys(spec.paths).forEach((path) => {
                const pathItem = spec.paths[path] || {};

                methods.forEach((method) => {
                    const operation = pathItem[method];

                    if (! operation) {
                        return;
                    }

                    const tags = Array.isArray(operation.tags) ? operation.tags : [];
                    const operationId = operation.operationId || `${method}-${path}`;
                    const summary = operation.summary || path;
                    const haystack = normalize([
                        method,
                        path,
                        operationId,
                        summary,
                        operation.description || '',
                        tags.join(' '),
                    ].join(' '));

                    operations.push({
                        method,
                        path,
                        operationId,
                        summary,
                        tags,
                        haystack,
                    });
                });
            });

            const closePanel = () => {
                panel.classList.remove('is-open');
                panel.innerHTML = '';
            };

            const openOperation = (operation) => {
                const hash = `#/operations/${encodeURIComponent(operation.operationId)}`;
                window.location.hash = hash;

                // Stoplight Elements listens to hash changes. Re-assigning helps when clicking the same result twice.
                setTimeout(() => {
                    if (window.location.hash !== hash) {
                        window.location.hash = hash;
                    }
                    docs.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 0);

                input.value = '';
                closePanel();
            };

            const render = () => {
                const query = normalize(input.value.trim());

                if (! query) {
                    closePanel();
                    return;
                }

                const queryParts = query.split(/\s+/).filter(Boolean);
                const results = operations.filter((operation) => {
                    return queryParts.every((part) => operation.haystack.indexOf(part) !== -1);
                }).slice(0, 30);

                if (! results.length) {
                    panel.innerHTML = '<div class="apidocs-search__empty">没有找到匹配的接口</div>';
                    panel.classList.add('is-open');
                    return;
                }

                panel.innerHTML = results.map((operation, index) => {
                    const tag = operation.tags.length ? operation.tags.join(' / ') : '未分组';

                    return `
                        <button class="apidocs-search__item" type="button" data-index="${index}" role="option">
                            <span class="apidocs-search__summary">
                                <span class="apidocs-search__method">${escapeHtml(operation.method)}</span>
                                <span>${escapeHtml(operation.summary)}</span>
                            </span>
                            <span class="apidocs-search__path">${escapeHtml(operation.path)}</span>
                            <span class="apidocs-search__tag">${escapeHtml(tag)} · ${escapeHtml(operation.operationId)}</span>
                        </button>
                    `;
                }).join('');

                Array.prototype.forEach.call(panel.querySelectorAll('.apidocs-search__item'), (button) => {
                    button.addEventListener('click', () => {
                        openOperation(results[Number(button.getAttribute('data-index'))]);
                    });
                });

                panel.classList.add('is-open');
            };

            input.addEventListener('input', render);
            input.addEventListener('keydown', (event) => {
                const firstItem = panel.querySelector('.apidocs-search__item');

                if (event.key === 'Escape') {
                    closePanel();
                } else if (event.key === 'Enter' && firstItem) {
                    event.preventDefault();
                    firstItem.click();
                }
            });

            document.addEventListener('click', (event) => {
                if (! event.target.closest('.apidocs-search')) {
                    closePanel();
                }
            });
        })();
    </script>
@endif

@if(data_get($config, 'ui.theme', 'light') === 'system')
    <script>
        var mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

        function updateTheme(e) {
            if (e.matches) {
                window.document.documentElement.setAttribute('data-theme', 'dark');
                window.document.getElementsByName('color-scheme')[0].setAttribute('content', 'dark');
            } else {
                window.document.documentElement.setAttribute('data-theme', 'light');
                window.document.getElementsByName('color-scheme')[0].setAttribute('content', 'light');
            }
        }

        mediaQuery.addEventListener('change', updateTheme);
        updateTheme(mediaQuery);
    </script>
@endif
</body>
</html>
