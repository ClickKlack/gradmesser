<script setup lang="ts">
import { computed } from 'vue';
import { appSubtitle } from '../app-subtitle';
import { BUILD_ID } from '../build-id';
import { t } from '../i18n';
import { currentSession } from '../session';
import { berlinClock } from '../target-time';
import AppLogo from './AppLogo.vue';
import NavIcon from './NavIcon.vue';

/**
 * Navigation am Desktop (SPEC 6.4): immer sichtbar, beschriftete Knöpfe mit Symbol. Nur die
 * Hauptansichten, damit alles ohne Scrollen passt; die übrigen Auswertungen
 * stehen unter „Mehr Auswertungen“.
 */
const subtitle = computed(() => appSubtitle(currentSession.value));
const today = berlinClock(new Date()).date;
const version = BUILD_ID.split('+')[0] ?? BUILD_ID;

const links = [
  { to: '/', key: 'navOverview', test: 'overview', icon: 'overview' },
  { to: '/tables', key: 'analysisTables', test: 'tables', icon: 'tables' },
  { to: '/history', key: 'analysisDay', test: 'day', icon: 'day' },
  {
    to: `/month/${today.slice(0, 7)}`,
    key: 'analysisThisMonth',
    test: 'this-month',
    icon: 'month',
  },
  { to: `/year/${today.slice(0, 4)}`, key: 'analysisThisYear', test: 'this-year', icon: 'year' },
  { to: '/records', key: 'analysisRecords', test: 'records', icon: 'records' },
  { to: '/frost', key: 'analysisFrost', test: 'frost', icon: 'frost' },
  { to: '/analysis/more', key: 'analysisMore', test: 'more', icon: 'more' },
  { to: '/settings', key: 'settingsTitle', test: 'settings', icon: 'settings' },
] as const;
</script>

<template>
  <nav class="side-nav" :aria-label="t('navLabel')">
    <RouterLink to="/" class="nav-home" data-test="nav-home">
      <AppLogo class="nav-logo" />
      <span class="nav-text">
        <span class="nav-name">{{ t('appName') }}</span>
        <span class="nav-subtitle">{{ subtitle }}</span>
      </span>
    </RouterLink>
    <RouterLink
      v-for="link in links"
      :key="link.test"
      :to="link.to"
      class="button button--small nav-link"
      :data-test="`nav-${link.test}`"
    >
      <NavIcon :name="link.icon" />
      {{ t(link.key) }}
    </RouterLink>
    <div class="nav-foot">
      <RouterLink to="/about" class="button button--small nav-link" data-test="nav-about">
        <NavIcon name="about" />
        {{ t('aboutTitle') }}
      </RouterLink>
      <p class="nav-version" data-test="nav-version">{{ t('navVersion', { version }) }}</p>
    </div>
  </nav>
</template>

<style scoped>
.side-nav {
  position: sticky;
  top: 0;
  flex: none;
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
  width: 15rem;
  height: 100vh;
  /* Bei großer Systemschrift darf die Leiste für sich scrollen. */
  overflow-y: auto;
  padding: var(--space-12);
  background: var(--color-surface);
  border-right: 1px solid var(--color-line);
}

.nav-home {
  display: flex;
  align-items: center;
  gap: var(--space-12);
  min-height: 4rem;
  margin-bottom: var(--space-8);
  color: var(--color-text);
  text-decoration: none;
}

.nav-logo {
  flex: none;
  width: 3rem;
  height: 3rem;
}

.nav-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.nav-name {
  font-size: 1.5rem;
  font-weight: 700;
  line-height: 1.1;
  color: var(--color-primary);
}

.nav-subtitle {
  font-size: 1.25rem;
  line-height: 1.2;
}

.nav-link {
  justify-content: flex-start;
  text-align: left;
}

/* Gewählte Ansicht: gefüllt, wie ein gewählter Umschalter. */
.nav-link.router-link-active {
  background: var(--color-primary);
  color: var(--color-surface);
}

.nav-foot {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
  margin-top: auto;
  padding-top: var(--space-8);
}

.nav-version {
  font-size: 1.25rem;
  text-align: center;
}
</style>
