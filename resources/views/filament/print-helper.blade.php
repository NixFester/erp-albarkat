<div id="albarkat-print-toast"
     role="status"
     aria-live="polite"
     style="display:none;position:fixed;bottom:1.25rem;right:1.25rem;z-index:99999;max-width:24rem;padding:0.75rem 1rem;border-radius:0.75rem;border:1px solid #166534;background:#f0fdf4;color:#064e3b;box-shadow:0 10px 25px -5px rgba(6,78,59,0.2);font-size:0.875rem;line-height:1.4;font-weight:500;">
</div>

<script>
    (function () {
        if (window.albarkatPrintOrFallback) {
            return;
        }

        let toastTimer = null;

        function showToast(message) {
            const el = document.getElementById('albarkat-print-toast');
            if (!el) {
                return;
            }
            el.textContent = message;
            el.style.display = 'block';
            if (toastTimer) {
                clearTimeout(toastTimer);
            }
            toastTimer = setTimeout(function () {
                el.style.display = 'none';
            }, 4500);
        }

        function openPdfInNewTab(pdfInlineUrl, docLabel, reason) {
            showToast(
                (reason || 'Print tidak didukung di perangkat ini.') +
                ' Membuka PDF ' + (docLabel || '') + ' di tab baru...'
            );
            const opened = window.open(pdfInlineUrl, '_blank', 'noopener,noreferrer');
            if (!opened) {
                window.location.assign(pdfInlineUrl);
            }
        }

        function isUnsupportedPrintEnvironment() {
            if (typeof window.print !== 'function') {
                return true;
            }
            const ua = navigator.userAgent || '';
            // In-app browsers / WebViews (WhatsApp, Instagram, Facebook, Line, WeChat, Android WebView)
            if (/FBAN|FBAV|Instagram|Line\/|MicroMessenger|WhatsApp|\bwv\b/i.test(ua)) {
                return true;
            }
            // iOS & iPadOS WebKit often silently ignores programmatic iframe.contentWindow.print()
            const isIos = /iPad|iPhone|iPod/i.test(ua) ||
                (navigator.platform === 'MacIntel' && (navigator.maxTouchPoints || 0) > 1);
            if (isIos) {
                return true;
            }
            return false;
        }

        function waitForRenderReady(iframeDoc, maxWaitMs) {
            return new Promise(function (resolve) {
                const start = Date.now();

                function poll() {
                    const container = iframeDoc.querySelector('.print-container');
                    const imgs = Array.prototype.slice.call(iframeDoc.images || []);
                    const imgsReady = imgs.every(function (img) {
                        return img.complete;
                    });
                    if (container && imgsReady) {
                        const fontsReady = iframeDoc.fonts && iframeDoc.fonts.ready
                            ? iframeDoc.fonts.ready
                            : Promise.resolve();
                        Promise.race([
                            fontsReady,
                            new Promise(function (r) { setTimeout(r, 600); })
                        ]).then(function () {
                            setTimeout(resolve, 150);
                        });
                        return;
                    }
                    if (Date.now() - start >= maxWaitMs) {
                        resolve();
                        return;
                    }
                    setTimeout(poll, 100);
                }

                poll();
            });
        }

        window.albarkatPrintOrFallback = function (printUrl, pdfInlineUrl, docLabel) {
            if (!printUrl) {
                if (pdfInlineUrl) {
                    openPdfInNewTab(pdfInlineUrl, docLabel, 'Halaman cetak tidak tersedia.');
                }
                return;
            }

            if (isUnsupportedPrintEnvironment()) {
                openPdfInNewTab(pdfInlineUrl, docLabel, 'Perangkat/browser ini memakai mode PDF.');
                return;
            }

            showToast('Menyiapkan tampilan cetak ' + (docLabel || '') + '...');

            const iframe = document.createElement('iframe');
            iframe.setAttribute('aria-hidden', 'true');
            iframe.style.position = 'fixed';
            iframe.style.left = '-10000px';
            iframe.style.top = '0';
            iframe.style.width = '210mm';
            iframe.style.height = '297mm';
            iframe.style.opacity = '0';
            iframe.style.pointerEvents = 'none';
            iframe.style.border = '0';

            let settled = false;
            let safetyCleanupTimer = null;

            function cleanup() {
                if (safetyCleanupTimer) {
                    clearTimeout(safetyCleanupTimer);
                    safetyCleanupTimer = null;
                }
                if (iframe.parentNode) {
                    iframe.parentNode.removeChild(iframe);
                }
            }

            function triggerFallback(reason) {
                if (settled) {
                    return;
                }
                settled = true;
                cleanup();
                openPdfInNewTab(pdfInlineUrl, docLabel, reason);
            }

            const loadTimeout = setTimeout(function () {
                triggerFallback('Halaman cetak lambat merespons.');
            }, 6000);

            iframe.onerror = function () {
                clearTimeout(loadTimeout);
                triggerFallback('Gagal memuat halaman cetak.');
            };

            iframe.onload = function () {
                clearTimeout(loadTimeout);
                if (settled) {
                    return;
                }

                let iframeWin = null;
                let iframeDoc = null;
                try {
                    iframeWin = iframe.contentWindow;
                    iframeDoc = iframe.contentDocument || (iframeWin && iframeWin.document);
                    if (!iframeWin || !iframeDoc || typeof iframeWin.print !== 'function') {
                        triggerFallback('Fungsi print tidak tersedia.');
                        return;
                    }
                } catch (err) {
                    triggerFallback('Tidak dapat mengakses frame cetak.');
                    return;
                }

                waitForRenderReady(iframeDoc, 2000).then(function () {
                    if (settled) {
                        return;
                    }

                    let beforePrintFired = false;
                    const onBeforePrint = function () {
                        beforePrintFired = true;
                    };
                    const onAfterPrint = function () {
                        settled = true;
                        cleanup();
                    };

                    try {
                        iframeWin.addEventListener('beforeprint', onBeforePrint);
                        iframeWin.addEventListener('afterprint', onAfterPrint);
                    } catch (e) {
                        // Ignore listener attachment errors on restricted windows
                    }

                    safetyCleanupTimer = setTimeout(cleanup, 60000);

                    const startedAt = Date.now();
                    try {
                        iframeWin.focus();
                        iframeWin.print();
                    } catch (err) {
                        triggerFallback('Gagal membuka dialog cetak.');
                        return;
                    }

                    const elapsed = Date.now() - startedAt;
                    setTimeout(function () {
                        if (settled) {
                            return;
                        }
                        if (!beforePrintFired && elapsed < 300) {
                            triggerFallback('Perangkat hanya menampilkan pratinjau tanpa dialog print.');
                        } else {
                            settled = true;
                        }
                    }, 1000);
                });
            };

            iframe.src = printUrl;
            document.body.appendChild(iframe);
        };
    })();
</script>
