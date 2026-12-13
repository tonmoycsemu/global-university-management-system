
(function () {
    "use strict";

    var scriptEl = document.currentScript;
    var BASE = "";
    try {
        if (scriptEl && scriptEl.src) {
            BASE = new URL("../../", scriptEl.src).href;
        }
    } catch (e) { BASE = ""; }

    var API_URL = BASE + "search-api.php";
    var RESULTS_URL = BASE + "search-results.php";

    var MIN_CHARS = 2;
    var DEBOUNCE_MS = 250;
    var MAX_DROPDOWN_ITEMS = 8;

    function ready(fn) {
        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", fn);
        } else {
            fn();
        }
    }

    ready(function () {
        var searchArea = document.querySelector(".search-input-area");
        if (!searchArea) return;

        var searchInput = searchArea.querySelector(".search-input");
        var searchBtn = searchArea.querySelector(".input-div button");
        var inputDiv = searchArea.querySelector(".input-div");
        var closeBtn = document.getElementById("close");

        if (!searchInput || !inputDiv) return;

        /* ---------- Styles (injected once) ---------- */
        if (!document.getElementById("global-search-styles")) {
            var style = document.createElement("style");
            style.id = "global-search-styles";
            style.textContent = [
                ".global-search-results{position:absolute;top:100%;left:0;width:100%;background:#fff;",
                "border:1px solid #ddd;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.08);",
                "margin-top:10px;max-height:420px;overflow-y:auto;z-index:99999;display:none;text-align:left}",
                ".global-search-results .gs-item{display:block;padding:14px 18px;border-bottom:1px solid #f0f0f0;",
                "text-decoration:none;color:#111}",
                ".global-search-results .gs-item:hover,.global-search-results .gs-item.gs-active{background:#faf7f8}",
                ".global-search-results .gs-title{font-weight:700;margin-bottom:6px}",
                ".global-search-results .gs-snippet{font-size:14px;color:#666;line-height:1.5}",
                ".global-search-results .gs-url{font-size:12px;color:#b51b46;margin-top:6px}",
                ".global-search-results .gs-all{display:block;padding:14px 18px;text-decoration:none;",
                "font-weight:700;color:#b51b46;background:#faf7f8}",
                ".global-search-results .gs-all:hover,.global-search-results .gs-all.gs-active{background:#f3e9ed}",
                ".global-search-results .gs-msg{padding:16px 18px;font-size:15px;color:#666}",
                ".global-search-results .gs-msg.gs-error{color:#c00}",
                ".global-search-results mark{background:#ffe9a8;color:inherit;padding:0 1px;border-radius:2px}"
            ].join("");
            document.head.appendChild(style);
        }

        /* ---------- Dropdown ---------- */
        var dropdown = document.createElement("div");
        dropdown.className = "global-search-results";
        dropdown.setAttribute("role", "listbox");
        inputDiv.style.position = "relative";
        inputDiv.appendChild(dropdown);

        searchInput.setAttribute("autocomplete", "off");
        searchInput.setAttribute("aria-autocomplete", "list");

        /* ---------- Helpers ---------- */
        function escapeHtml(str) {
            return String(str == null ? "" : str).replace(/[&<>"']/g, function (m) {
                return ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[m];
            });
        }

        function escapeRegex(str) {
            return str.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        }

        // Escape first, then wrap matches in <mark> (safe against XSS)
        function highlight(text, query) {
            var safe = escapeHtml(text);
            var words = query.split(/\s+/).filter(Boolean).map(function (w) {
                return escapeRegex(escapeHtml(w));
            });
            if (!words.length) return safe;
            return safe.replace(new RegExp("(" + words.join("|") + ")", "gi"), "<mark>$1</mark>");
        }

        function resultUrl(item) {
            var url = String(item.url || "");
            // Block javascript: / data: links, allow relative and http(s)
            if (/^\s*(javascript|data|vbscript):/i.test(url)) return "#";
            if (/^[a-z][a-z0-9+.-]*:/i.test(url) || url.charAt(0) === "/") return url;
            return BASE + url;
        }

        function goToResultsPage(q) {
            window.location.href = RESULTS_URL + "?q=" + encodeURIComponent(q);
        }

        function showMessage(text, isError) {
            dropdown.innerHTML = '<div class="gs-msg' + (isError ? " gs-error" : "") + '">' + text + "</div>";
            dropdown.style.display = "block";
        }

        function closeDropdown() {
            dropdown.style.display = "none";
            dropdown.innerHTML = "";
            activeIndex = -1;
        }

        /* ---------- Rendering ---------- */
        var activeIndex = -1;

        function getLinks() {
            return dropdown.querySelectorAll(".gs-item, .gs-all");
        }

        function setActive(index) {
            var links = getLinks();
            if (!links.length) return;
            if (index < 0) index = links.length - 1;
            if (index >= links.length) index = 0;
            Array.prototype.forEach.call(links, function (el) { el.classList.remove("gs-active"); });
            links[index].classList.add("gs-active");
            links[index].scrollIntoView({ block: "nearest" });
            activeIndex = index;
        }

        function renderResults(results, query) {
            activeIndex = -1;

            if (!Array.isArray(results) || !results.length) {
                showMessage("No results found for <strong>" + escapeHtml(query) + "</strong>", false);
                return;
            }

            var html = "";
            results.slice(0, MAX_DROPDOWN_ITEMS).forEach(function (item) {
                html +=
                    '<a class="gs-item" role="option" href="' + escapeHtml(resultUrl(item)) + '">' +
                    '<div class="gs-title">' + highlight(item.title || item.url, query) + "</div>" +
                    '<div class="gs-snippet">' + highlight(item.snippet || "", query) + "</div>" +
                    '<div class="gs-url">' + escapeHtml(item.url) + "</div>" +
                    "</a>";
            });

            html += '<a class="gs-all" href="' + escapeHtml(RESULTS_URL + "?q=" + encodeURIComponent(query)) + '">' +
                    "View all results</a>";

            dropdown.innerHTML = html;
            dropdown.style.display = "block";
        }

        /* ---------- Searching ---------- */
        var currentController = null;
        var requestId = 0;

        async function doSearch(query) {
            if (currentController) currentController.abort();

            if (query.length < MIN_CHARS) {
                closeDropdown();
                return;
            }

            var myId = ++requestId;
            currentController = typeof AbortController !== "undefined" ? new AbortController() : null;

            showMessage("Searching...", false);

            try {
                var res = await fetch(API_URL + "?q=" + encodeURIComponent(query), {
                    signal: currentController ? currentController.signal : undefined,
                    headers: { "Accept": "application/json" }
                });
                if (!res.ok) throw new Error("HTTP " + res.status);

                // Read as text first so PHP warnings don't crash with a confusing error
                var raw = await res.text();
                var data = JSON.parse(raw.replace(/^\uFEFF/, "").trim());

                // Ignore outdated responses
                if (myId !== requestId) return;
                // Ignore if the user cleared / changed the input meanwhile
                if (searchInput.value.trim() !== query) return;

                renderResults(data, query);
            } catch (err) {
                if (err && err.name === "AbortError") return;
                if (myId !== requestId) return;
                showMessage("Search failed. Please try again.", true);
            }
        }

        /* ---------- Events ---------- */
        var debounceTimer;
        searchInput.addEventListener("input", function () {
            clearTimeout(debounceTimer);
            var q = searchInput.value.trim();

            if (!q) {
                requestId++;
                if (currentController) currentController.abort();
                closeDropdown();
                return;
            }

            debounceTimer = setTimeout(function () { doSearch(q); }, DEBOUNCE_MS);
        });

        searchInput.addEventListener("focus", function () {
            if (searchInput.value.trim().length >= MIN_CHARS && !dropdown.innerHTML) {
                doSearch(searchInput.value.trim());
            } else if (dropdown.innerHTML) {
                dropdown.style.display = "block";
            }
        });

        searchInput.addEventListener("keydown", function (e) {
            var open = dropdown.style.display === "block";

            if (e.key === "ArrowDown" && open) {
                e.preventDefault();
                setActive(activeIndex + 1);
            } else if (e.key === "ArrowUp" && open) {
                e.preventDefault();
                setActive(activeIndex - 1);
            } else if (e.key === "Escape") {
                closeDropdown();
            } else if (e.key === "Enter") {
                e.preventDefault();
                var links = getLinks();
                if (open && activeIndex > -1 && links[activeIndex]) {
                    window.location.href = links[activeIndex].href;
                    return;
                }
                var q = searchInput.value.trim();
                if (q) goToResultsPage(q);
            }
        });

        if (searchBtn) {
            searchBtn.setAttribute("type", "button");
            searchBtn.addEventListener("click", function (e) {
                e.preventDefault();
                var q = searchInput.value.trim();
                if (q) goToResultsPage(q);
                else searchInput.focus();
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener("click", function () {
                clearTimeout(debounceTimer);
                requestId++;
                if (currentController) currentController.abort();
                closeDropdown();
            });
        }

        document.addEventListener("click", function (e) {
            if (!searchArea.contains(e.target)) closeDropdown();
        });
    });
})();