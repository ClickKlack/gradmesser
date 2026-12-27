<script setup lang="ts">
import { computed } from 'vue';
import { appSubtitle } from '../app-subtitle';
import AppLogo from './AppLogo.vue';
import NavIcon from './NavIcon.vue';
import { t } from '../i18n';
import { currentSession } from '../session';

const subtitle = computed(() => appSubtitle(currentSession.value));
</script>

<template>
  <header class="app-bar">
    <RouterLink to="/" class="app-home" data-test="app-home">
      <AppLogo class="app-logo" />
      <span class="app-text">
        <span class="app-name">{{ t('appName') }}</span>
        <span class="app-subtitle">{{ subtitle }}</span>
      </span>
    </RouterLink>
    <!-- Nur Symbol, damit der Knopf neben dem Namen nicht zu präsent ist (SPEC 14). -->
    <RouterLink
      to="/settings"
      class="button button--small settings-button"
      :aria-label="t('settingsTitle')"
      :title="t('settingsTitle')"
      data-test="app-settings"
    >
      <NavIcon name="settings" />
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

.settings-button {
  flex: none;
  width: 4rem;
  padding: 0;
}

.app-subtitle {
  font-size: 1.25rem;
}
</style>
