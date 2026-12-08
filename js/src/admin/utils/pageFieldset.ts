/** @internal */
export const pageFields: readonly string[] = ['title', 'slug', 'isHidden', 'isRestricted'];

/**
 * Core types `fields` as string[], but the JSON:API server reads fields[<type>].
 *
 * @internal
 */
export const pageFieldset = { pages: pageFields.join(',') } as unknown as string[];
