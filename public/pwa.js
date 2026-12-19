if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(error => {
        console.warn('Offline reading unavailable', error);
    });

    const chapter = document.querySelector('.page-current .prose');
    if (chapter?.querySelector('[id^="verse-"]')) {
        try {
            localStorage.setItem('offlineChapter', JSON.stringify({
                title: document.title,
                text: chapter.innerText,
            }));
        } catch {
            // Reading online still works when browser storage is disabled or full.
        }
    }
}
