import type { ZodSchema } from 'zod';

/**
 * Per-module, per-view Zod schema for route params.
 * core/parseRoute takes this as input so it does not have to import
 * web/features/ — preserving the core/web boundary.
 */
export type ViewSchemaMap = Record<
  string, // moduleId
  Record<string, { params: ZodSchema }>
>;
