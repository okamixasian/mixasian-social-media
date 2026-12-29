const extensionsByMimeType: Record<string, string[]> = {
    'image/jpeg': ['jpg', 'jpeg'],
    'image/png': ['png'],
    'image/webp': ['webp'],
    'video/mp4': ['mp4'],
};

export function selectionError(
    selected: File[],
    total: number,
    limit: number,
    accept: string,
): string | undefined {
    if (total > limit) {
        return `Choose up to ${limit} ${limit === 1 ? 'file' : 'files'}.`;
    }

    const acceptedTypes = accept.split(',').map((type) => type.trim());
    for (const file of selected) {
        const extension =
            file.name.match(/\.([^.]+)$/)?.[1].toLowerCase() ?? '';
        const matchingType = acceptedTypes.find((type) =>
            extensionsByMimeType[type]?.includes(extension),
        );
        if (
            !matchingType ||
            (file.type &&
                file.type !== 'application/octet-stream' &&
                file.type !== matchingType)
        ) {
            return 'Choose a file in a supported format.';
        }

        const maxMegabytes = matchingType === 'video/mp4' ? 48 : 8;
        if (file.size > maxMegabytes * 1024 * 1024) {
            return `Each selected file must be ${maxMegabytes} MB or smaller.`;
        }
    }

    return undefined;
}
