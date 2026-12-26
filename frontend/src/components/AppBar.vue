<script setup lang="ts">
import { computed } from 'vue';
import { appSubtitle } from '../app-subtitle';
import { t } from '../i18n';
import { currentSession } from '../session';

const subtitle = computed(() => appSubtitle(currentSession.value));
</script>

<template>
  <header class="app-bar">
    <RouterLink to="/" class="app-home" data-test="app-home">
      <!-- Eingebettet statt als Datei, damit das Symbol auch offline sofort da ist. -->
      <svg class="app-logo" viewBox="0 0 512 512" aria-hidden="true" focusable="false">
        <rect width="512" height="512" rx="96" fill="#0b4a6f" />
        <g transform="translate(-26 -8)">
          <rect x="206" y="90" width="100" height="260" rx="50" fill="#ffffff" />
          <circle cx="256" cy="366" r="76" fill="#ffffff" />
          <rect x="237" y="186" width="38" height="180" rx="19" fill="#e0552b" />
          <circle cx="256" cy="366" r="48" fill="#e0552b" />
          <path
            d="M336 140H384M336 192H366M336 244H384M336 296H366"
            stroke="#ffffff"
            stroke-width="16"
            stroke-linecap="round"
            fill="none"
          />
        </g>
      </svg>
      <span class="app-text">
        <span class="app-name">{{ t('appName') }}</span>
        <span class="app-subtitle">{{ subtitle }}</span>
      </span>
    </RouterLink>
    <RouterLink to="/settings" class="button button--small" data-test="app-settings">
      {{ t('settingsTitle') }}
    </RouterLink>
  </header>
</template>

<style scoped>
.app-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--space-16);
  padding: var(--space-8) var(--space-20);
  background: var(--color-surface);
  border-bottom: 1px solid var(--color-line);
}

.app-home {
  display: flex;
  align-items: center;
  gap: var(--space-12);
  min-height: 4rem;
  color: var(--color-text);
  text-decoration: none;
}

.app-home:focus-visible {
  outline: 4px solid var(--color-text);
  outline-offset: 2px;
}

.app-logo {
  flex: none;
  width: 3rem;
  height: 3rem;
}

.app-text {
  display: flex;
  flex-direction: column;
}

.app-name {
  font-size: 1.625rem;
  font-weight: 700;
  line-height: 1.1;
  color: var(--color-primary);
}

.app-subtitle {
  font-size: 1.25rem;
}
</style>
