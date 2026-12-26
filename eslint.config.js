import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';
import tseslint from 'typescript-eslint';

export default tseslint.config(
  {
    ignores: ['vendor/', 'node_modules/', 'public/', 'build/', 'local/', 'coverage/'],
  },
  js.configs.recommended,
  ...tseslint.configs.strict,
  ...vue.configs['flat/recommended'],
  {
    files: ['**/*.vue'],
    languageOptions: { parserOptions: { parser: tseslint.parser } },
  },
  {
    rules: {
      '@typescript-eslint/no-explicit-any': 'error',
      // Unbekannte Namen findet schon TypeScript, und es kennt die Browser-Globals.
      'no-undef': 'off',
    },
  },
  prettier,
);
