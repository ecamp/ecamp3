import vueEslintConfigPrettier from '@vue/eslint-config-prettier'

import { includeIgnoreFile } from '@eslint/compat'
import localRules from 'eslint-plugin-local-rules'
import promise from 'eslint-plugin-promise'
import vueEslint from 'eslint-plugin-vue'
import vueScopedCssEslint from 'eslint-plugin-vue-scoped-css'
import globals from 'globals'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import js from '@eslint/js'

const __filename = fileURLToPath(import.meta.url)
const __dirname = path.dirname(__filename)
const gitignorePath = path.resolve(__dirname, '.gitignore')
export default [
  ...vueEslint.configs['flat/recommended'],
  ...vueScopedCssEslint.configs['flat/recommended'],
  js.configs.recommended,
  {
    ignores: ['data/', 'dist/', 'public/twemoji/'],
  },

  includeIgnoreFile(gitignorePath),

  vueEslintConfigPrettier,

  {
    plugins: {
      'local-rules': localRules,
      promise,
    },

    linterOptions: {
      reportUnusedDisableDirectives: 'error',
    },

    languageOptions: {
      globals: {
        ...globals.node,
        ...globals.browser,
      },

      parserOptions: {
        ecmaVersion: 2022,
      },
    },

    rules: {
      'prefer-const': 'error',
      'prettier/prettier': 'error',
      'promise/param-names': 'error',

      'vue/block-order': [
        'error',
        {
          order: ['template', 'script', 'style'],
        },
      ],

      'vue/multi-word-component-names': 'off',
      'vue/no-reserved-component-names': ['error', { htmlElementCaseSensitive: true }],
      'vue/no-deprecated-v-bind-sync': 'off',
      'vue/require-explicit-emits': 'error',
      'vue/custom-event-name-casing': ['error', 'camelCase'],
      'vue/v-on-event-hyphenation': ['error'],

      'vue/no-unused-vars': ['error', { ignorePattern: '^_' }],
      'no-unused-vars': [
        'error',
        {
          argsIgnorePattern: '^_$',
        },
      ],

      'local-rules/matchingTranslationKeys': [
        'error',
        {
          ignoreKeysRegex:
            '^(global|entity|contentNode\\.[a-z][a-zA-Z]+|print\\.(global|activity|cover|picasso|program|config|story|safetyConsiderations|toc|activityList))\\..+',
          translationKeyPropRegex: '[a-zA-Z0-9]-i18n-key$',
        },
      ],

      'vue/no-mutating-props': [
        'error',
        {
          shallowOnly: true,
        },
      ],
    },
  },

  {
    files: ['src/pdf/**/*.vue'],
    rules: {
      'vue/valid-v-for': 'off', // no mutations in the pdf tree -> no v-for key needed
      'vue/no-reserved-component-names': 'off', // name clashes of react-pdf components
      'vue-scoped-css/enforce-style-type': 'off', // pdf styles are global by design
    },
  },
]
