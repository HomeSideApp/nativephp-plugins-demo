import { defineConfig } from 'vite';

/**
 * The JavaScript tests for the stack variants.
 *
 * They import the plugins' clients straight from `vendor/` — plain ESM, no
 * build step — and stub `fetch`, so the default Node environment is enough and
 * no browser has to be installed.
 */
export default defineConfig({
    test: {
        include: ['stacks/**/tests/*.spec.{js,ts}'],
        environment: 'node',
        clearMocks: true,
    },
});
