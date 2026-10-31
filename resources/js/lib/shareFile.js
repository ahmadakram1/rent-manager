function filenameFromDisposition(header, fallback) {
    if (!header) {
        return fallback;
    }

    const encoded = header.match(/filename\*=UTF-8''([^;]+)/i);

    if (encoded) {
        try {
            return decodeURIComponent(encoded[1].trim());
        } catch {
            // keep fallback
        }
    }

    const quoted = header.match(/filename="([^"]+)"/i);

    if (quoted) {
        return quoted[1];
    }

    const plain = header.match(/filename=([^;]+)/i);

    return plain ? plain[1].trim() : fallback;
}

export async function shareOrDownload(url, fallbackName = 'file') {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });

    if (!response.ok) {
        throw new Error('تعذر تجهيز الملف.');
    }

    const blob = await response.blob();
    const name = filenameFromDisposition(response.headers.get('Content-Disposition'), fallbackName);
    const type = blob.type && blob.type !== 'application/octet-stream' ? blob.type : 'application/octet-stream';
    const file = new File([blob], name, { type });

    if (navigator.canShare?.({ files: [file] })) {
        try {
            await navigator.share({ files: [file], title: name });
        } catch (error) {
            if (error?.name === 'AbortError') {
                return;
            }

            throw error;
        }

        return;
    }

    const objectUrl = URL.createObjectURL(file);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = name;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 2000);
}
