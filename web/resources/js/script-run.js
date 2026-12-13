const runForm = document.querySelector('[data-run-form]');

if (runForm) {
    const dialog = document.querySelector('[data-run-popup]');
    const status = dialog.querySelector('[data-run-popup-status]');
    const frame = dialog.querySelector('[data-run-frame]');
    const button = runForm.querySelector('[data-run-button]');
    const csrf = runForm.querySelector('input[name="_token"]');
    let run = runForm.dataset.statusUrl ? {
        status_url: runForm.dataset.statusUrl,
        frame_url: runForm.dataset.frameUrl,
    } : null;
    let starting = false;
    let watcher;
    let timer;
    let frameUrl;

    function showStatus(message) {
        if (status.textContent !== message) {
            status.textContent = message;
        }
    }

    function forgetRun(message) {
        run = null;
        button.textContent = 'Run Test';
        showStatus(message);
    }

    function stopWatching() {
        watcher?.abort();
        clearTimeout(timer);
        frame.hidden = true;
        frame.removeAttribute('src');
        if (frameUrl) {
            URL.revokeObjectURL(frameUrl);
            frameUrl = null;
        }
    }

    async function showFrame(signal) {
        const response = await fetch(run.frame_url, { signal, cache: 'no-store' });
        if (response.status !== 200 || response.headers.get('Content-Type') !== 'image/png') {
            return;
        }

        const image = await response.blob();
        if (signal.aborted || !dialog.open) {
            return;
        }

        const previousUrl = frameUrl;
        frameUrl = URL.createObjectURL(image);
        frame.src = frameUrl;
        frame.hidden = false;
        if (previousUrl) {
            URL.revokeObjectURL(previousUrl);
        }
        showStatus('Tes sedang berjalan…');
    }

    function watchRun() {
        stopWatching();
        watcher = new AbortController();
        const { signal } = watcher;
        let failedPolls = 0;

        async function poll() {
            try {
                const response = await fetch(run.status_url, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal,
                });
                if (signal.aborted || !dialog.open) {
                    return;
                }
                if ([401, 403, 404].includes(response.status)) {
                    forgetRun('Proses tes ini sudah tidak tersedia.');
                    return;
                }
                if (!response.ok) {
                    throw new Error('Could not read the run status.');
                }

                const result = await response.json();
                if (signal.aborted || !dialog.open) {
                    return;
                }
                failedPolls = 0;

                switch (result.state) {
                    case 'finished':
                        stopWatching();
                        window.location.assign(result.result_url);
                        return;
                    case 'unavailable':
                        forgetRun('Tes tidak dapat diselesaikan. Coba lagi.');
                        return;
                    case 'queued':
                        showStatus('Menunggu giliran tes…');
                        break;
                    case 'running':
                        if (frame.hidden) {
                            showStatus('Menunggu tampilan browser…');
                        }
                        await showFrame(signal);
                        break;
                }
            } catch {
                if (signal.aborted) {
                    return;
                }
                if (++failedPolls >= 5) {
                    showStatus('Koneksi terputus. Tutup dan buka kembali pratinjau untuk melihat status.');
                    return;
                }
            }

            if (!signal.aborted && dialog.open) {
                timer = setTimeout(poll, 1000);
            }
        }

        poll();
    }

    runForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (dialog.open) {
            return;
        }
        dialog.showModal();
        showStatus('Menyiapkan tes…');

        if (run) {
            watchRun();
            return;
        }
        if (starting) {
            return;
        }

        starting = true;
        try {
            const response = await fetch(runForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf.value },
            });
            if (response.status !== 202) {
                throw new Error('Could not start the run.');
            }
            run = await response.json();
            button.textContent = 'Lihat proses tes';
            if (dialog.open) {
                watchRun();
            }
        } catch {
            forgetRun('Tes tidak dapat dimulai. Coba lagi.');
        } finally {
            starting = false;
        }
    });

    dialog.addEventListener('close', stopWatching);
    window.addEventListener('pagehide', stopWatching);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && dialog.open && run) {
            watchRun();
        }
    });
}
