/** @internal */
export const pageFields: readonly string[] = ['title', 'slug', 'isHidden', 'isRestricted'];

/** @internal */
export const pageFieldset: Record<string, string> = { pages: pageFields.join(',') };
