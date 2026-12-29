import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { resolve, dirname } from 'path';
import { fileURLToPath } from 'url';

const __dirname = dirname(fileURLToPath(import.meta.url));

// Shim require() for CJS modules bundled inside the IIFE that reference externals.
// This is needed because Rolldown externalizes ESM imports but not CJS require() calls.
const requireShimBanner = `var require=function(m){var g={"react":React,"react-dom":ReactDOM,"react-dom/client":ReactDOM};if(g[m])return g[m];throw new Error("Cannot require "+m)};`;

/**
 * translate.wordpress.org collects texts from the built script and knows a call only by its name. The copies of
 * __() in core/ lose theirs, so here core/ takes the functions of WordPress straight.
 */
const wordpressTexts = {
  name: 'minpin-wordpress-texts',
  enforce: 'pre',
  transform(code, id) {
    return /\/AdminApp\/core\/.+\.tsx?$/.test(id) ? code.replace(/(import \{[^}]*\} from )'@core\/i18n'/, "$1'@wordpress/i18n'") : null;
  },
};

export default defineConfig({
  // Relative base so the built CSS emits url(./admin-spa.woff2) (resolved against
  // the stylesheet's own directory) instead of a root-absolute url(/admin-spa.woff2)
  // that 404s from the site root. Safe here: single IIFE bundle, no code-split/dynamic
  // imports; JS/CSS are enqueued by absolute plugin URL from PHP.
  base: './',
  define: {
    'process.env.NODE_ENV': JSON.stringify('production'),
  },
  plugins: [wordpressTexts, react({ jsxRuntime: 'classic' }), tailwindcss()],
  resolve: {
    alias: {
      'react/jsx-runtime': resolve(__dirname, 'src/Frontend/AdminApp/jsx-runtime.ts'),
      '@': resolve(__dirname, 'src/Frontend/AdminApp'),
    },
  },
  build: {
    outDir: 'assets/js/admin-spa',
    emptyOutDir: true,
    cssCodeSplit: false,
    // Maps are for `npm run dev:admin`: the archive has the sources, and a link to a missing map is a 404.
    sourcemap: process.argv.includes('--watch'),
    // The libraries inside the script and their licenses.
    license: { fileName: 'licenses.md' },
    rollupOptions: {
      input: resolve(__dirname, 'src/Frontend/AdminApp/index.tsx'),
      external: [
        'react',
        'react-dom',
        'react-dom/client',
        '@wordpress/components',
        '@wordpress/element',
        // The page's own copy: WordPress gives the translations to that one.
        '@wordpress/i18n',
      ],
      output: {
        format: 'iife',
        name: 'MinPinAdminSpa',
        banner: requireShimBanner,
        entryFileNames: 'admin-spa.js',
        assetFileNames: 'admin-spa.[ext]',
        globals: {
          'react': 'React',
          'react-dom': 'ReactDOM',
          'react-dom/client': 'ReactDOM',
          '@wordpress/components': 'wp.components',
          '@wordpress/element': 'wp.element',
          '@wordpress/i18n': 'wp.i18n',
        },
      },
    },
  },
});
