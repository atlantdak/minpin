import { defineConfig } from 'vite';
import preact from '@preact/preset-vite';
import { basename, resolve, dirname } from 'path';
import { fileURLToPath } from 'url';

const __dirname = dirname(fileURLToPath(import.meta.url));

/**
 * Themes style bare buttons, headings and fields (".entry-content h3"). Every rule of the form gets
 * its container in front, so that it wins over them without !important.
 */
const inContainer = {
  postcssPlugin: 'minpin-in-container',
  Once(root) {
    root.walkRules((rule) => {
      if (/keyframes$/.test(rule.parent.name || '')) return;
      rule.selectors = rule.selectors.map((one) => (/^:root|minpin-appointment-form|^:global\(html\)|^\[dir/.test(one) ? one : `:global(.minpin-appointment-form) ${one}`));
    });
  },
};

export default defineConfig({
  plugins: [preact()],
  css: {
    postcss: { plugins: [inContainer] },
    // Looks from other plugins style the form by these names, so a new version keeps them: baf-services-price.
    modules: { generateScopedName: (name, file) => `baf-${basename(file).split('.')[0]}-${name}` },
  },
  build: {
    outDir: 'assets/js/appointment-form',
    emptyOutDir: true,
    lib: {
      entry: resolve(__dirname, 'src/Frontend/AppointmentForm/index.jsx'),
      formats: ['es'],
      fileName: () => 'appointment-form.js',
    },
    cssCodeSplit: false,
    sourcemap: true,
    rollupOptions: {
      output: {
        assetFileNames: 'appointment-form.[ext]',
      },
    },
  },
});
