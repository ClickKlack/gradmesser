<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import type { AboutData, LibraryLicense } from '../about-data';
import { fetchAbout } from '../api/about';
import { fetchStatus } from '../api/status';
import PageHeader from '../components/PageHeader.vue';
import { formatLongDate } from '../format';
import { t } from '../i18n';

// Liegt in public/ und wird nicht gebündelt; als Bindung bleibt der Pfad unverändert.
const ICON_URL = '/app-icons/icon-192.png';
const DWD_URL = 'https://www.dwd.de/';
const CC_BY_URL = 'https://creativecommons.org/licenses/by/4.0/deed.de';

const about = ref<AboutData | null>(null);
const repositoryUrl = ref<string | null>(null);
const failed = ref(false);

// Der Verweis zeigt auf den Stand der laufenden Version, nicht auf den neuesten.
const sourceCodeUrl = computed(() =>
  about.value && repositoryUrl.value
    ? `${repositoryUrl.value.replace(/\/+$/, '')}/tree/v${about.value.build.version}`
    : null,
);

const libraryGroups = computed<{ title: string; items: LibraryLicense[] }[]>(() =>
  about.value
    ? [
        { title: t('aboutSoftwareServer'), items: about.value.libraries.backend },
        { title: t('aboutSoftwareBrowser'), items: about.value.libraries.frontend },
      ]
    : [],
);

onMounted(async () => {
  try {
    about.value = await fetchAbout();
  } catch {
    failed.value = true;
    return;
  }
  // Ohne Server bleibt die Seite lesbar, nur der Verweis zum Quellcode fehlt.
  try {
    repositoryUrl.value = (await fetchStatus()).repository_url;
  } catch {
    repositoryUrl.value = null;
  }
});
</script>

<template>
  <div class="page">
    <PageHeader :title="t('aboutTitle')" back-to="/settings" />

    <p v-if="failed" class="notice" role="alert">{{ t('aboutUnavailable') }}</p>
    <p v-else-if="!about">{{ t('aboutLoading') }}</p>

    <template v-else>
      <section class="card identity">
        <img :src="ICON_URL" alt="" width="96" height="96" />
        <div>
          <p class="identity-name">{{ t('appName') }}</p>
          <p>
            {{
              t('versionLine', {
                version: about.build.version,
                date: formatLongDate(about.build.build_date),
              })
            }}
          </p>
          <p class="commit">{{ about.build.commit }}</p>
        </div>
      </section>

      <section class="card">
        <h2 class="section-title">{{ t('aboutWhatHeading') }}</h2>
        <p>{{ t('aboutWhatText') }}</p>
      </section>

      <p class="made-with">{{ t('aboutMadeWith') }}</p>

      <section class="card">
        <h2 class="section-title">{{ t('aboutNewsHeading') }}</h2>
        <div v-for="entry in about.changelog" :key="entry.version" class="news-entry">
          <h3 class="news-title">
            {{ t('versionLine', { version: entry.version, date: formatLongDate(entry.date) }) }}
          </h3>
          <ul>
            <li v-for="item in entry.items" :key="item">{{ item }}</li>
          </ul>
        </div>
      </section>

      <section class="card">
        <h2 class="section-title">{{ t('aboutSourcesHeading') }}</h2>
        <dl class="sources">
          <dt>{{ t('aboutSourceReadings') }}</dt>
          <dd>{{ t('aboutSourceReadingsText') }}</dd>
          <dt>{{ t('aboutSourceComparison') }}</dt>
          <dd>
            {{ t('aboutSourceComparisonText') }}
            <br />
            <a :href="DWD_URL" target="_blank" rel="noopener" class="text-link">{{
              t('aboutSourceComparisonDwd')
            }}</a>
            ·
            <a :href="CC_BY_URL" target="_blank" rel="noopener" class="text-link">{{
              t('aboutSourceComparisonLicense')
            }}</a>
          </dd>
          <dt>{{ t('aboutSourceFont') }}</dt>
          <dd>{{ t('aboutSourceFontText') }}</dd>
          <dt>{{ t('aboutSourceIcon') }}</dt>
          <dd>{{ t('aboutSourceIconText') }}</dd>
          <dt>{{ t('aboutSourceSoftware') }}</dt>
          <dd>
            <div v-for="group in libraryGroups" :key="group.title" class="library-group">
              <h3 class="news-title">{{ group.title }}</h3>
              <details v-for="library in group.items" :key="library.name" class="library">
                <summary>
                  <span class="library-name">{{ library.name }}</span>
                  {{ library.version }}, {{ library.license }}
                </summary>
                <pre class="license-text">{{ library.text }}</pre>
              </details>
            </div>
          </dd>
        </dl>
      </section>

      <section v-if="sourceCodeUrl" class="card">
        <h2 class="section-title">{{ t('aboutSourceCodeHeading') }}</h2>
        <a :href="sourceCodeUrl" target="_blank" rel="noopener" class="text-link">{{
          t('aboutSourceCodeLink', { version: about.build.version })
        }}</a>
      </section>
    </template>
  </div>
</template>

<style scoped>
.identity {
  display: flex;
  align-items: center;
  gap: var(--space-20);
}

.identity img {
  border-radius: var(--radius-large);
}

.identity-name {
  font-size: 1.75rem;
  font-weight: 700;
  color: var(--color-primary);
}

.commit {
  font-size: 1.25rem;
  font-variant-numeric: tabular-nums;
}

.made-with {
  font-size: 1.5rem;
  font-weight: 700;
  text-align: center;
}

.news-entry + .news-entry,
.library-group + .library-group {
  margin-top: var(--space-20);
}

.news-title {
  margin: 0 0 var(--space-8);
  font-size: 1.25rem;
  font-weight: 700;
}

ul {
  margin: 0;
  padding-left: var(--space-24);
}

.sources {
  margin: 0;
}

.sources dt {
  font-weight: 700;
}

.sources dd {
  margin: 0 0 var(--space-16);
}

.library {
  border-top: 1px solid var(--color-line);
  padding: var(--space-8) 0;
}

.library summary {
  min-height: 3rem;
  cursor: pointer;
}

.library-name {
  font-weight: 700;
}

.license-text {
  max-height: 20rem;
  overflow: auto;
  margin: var(--space-8) 0 0;
  padding: var(--space-12);
  background: var(--color-background);
  border-radius: var(--radius-small);
  font-size: 1rem;
  white-space: pre-wrap;
}
</style>
