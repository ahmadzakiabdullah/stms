import { z } from 'zod';

/**
 * Keep the short "Required" message that zod 3 showed for missing fields;
 * zod 4 would otherwise show "Invalid input: expected string, received undefined".
 * Every other issue keeps zod's default (or the schema's custom) message.
 */
z.config({
    customError: (issue) => (issue.code === 'invalid_type' && issue.input === undefined ? 'Required' : undefined),
});
