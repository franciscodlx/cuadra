// Conventional Commits. Los mensajes van en español; el tipo, en inglés (feat, fix, docs…).
export default {
  extends: ['@commitlint/config-conventional'],
  rules: {
    'scope-enum': [1, 'always', ['domain', 'app', 'pey', 'muse', 'api', 'web', 'e2e', 'infra', 'docs', 'ci', 'deps']],
    'subject-case': [0],
  },
};
