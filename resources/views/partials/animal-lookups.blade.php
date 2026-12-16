@once
// Each page instance owns its results. Never put lookup data in shared HTTP storage.
function animalLookups() {
    const cache = new Map(), pending = new Map();
    let version = 0;
    function clear() {
        version++;
        cache.clear();
    }
    window.addEventListener('pagehide', clear);
    window.addEventListener('online', clear);
    document.addEventListener('visibilitychange', () => { if (document.hidden) clear(); });
    window.addEventListener('monitoring-reports-synced', clear);
    return {
        clear,
        get(key, signal, load) {
            const hit = cache.get(key);
            if (hit?.expires > Date.now()) return Promise.resolve(hit.data);
            const current = pending.get(key);
            if (current && !current.signal.aborted && current.version === version) return current.promise;
            const job = {signal, version};
            job.promise = load().then(data => {
                signal.throwIfAborted();
                if (!Array.isArray(data)) throw new Error('Invalid animal lookup response.');
                if (job.version === version) {
                    if (cache.size >= 12) cache.delete(cache.keys().next().value);
                    cache.set(key, {data, expires: Date.now() + 60000});
                }
                return data;
            }).catch(error => {
                if (!signal.aborted) clear();
                throw error;
            }).finally(() => {
                if (pending.get(key) === job) pending.delete(key);
            });
            pending.set(key, job);
            return job.promise;
        },
    };
}
@endonce
