export function startPolling(element) {
    const check = async () => {
        try {
            const response = await fetch(element.dataset.poll, { headers: { Accept: 'application/json' } });
            if (response.status === 404) return location.reload();
            const { status } = await response.json();
            if (status !== element.dataset.status) return location.reload();
        } catch {
            // Connection lost for a moment: the next round tries again.
        }
        setTimeout(check, 1500);
    };
    setTimeout(check, 1000);
}
