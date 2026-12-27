<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppBar from './components/AppBar.vue';
import SideNav from './components/SideNav.vue';
import { t } from './i18n';
import { updating } from './updating';
import { useWideScreen } from './wide-screen';

const route = useRoute();
const wide = useWideScreen();
// Ohne Kopf: Erfassung (Ziffernblock muss ganz passen) sowie Koppeln und Anmelden.
const showBar = computed(() => route.matched.length > 0 && route.meta.bare !== true);
// Am Desktop ersetzt die Navigation links den Kopf (SPEC 6.4).
const showNav = computed(() => showBar.value && wide.value);
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell--nav': showNav }">
    <SideNav v-if="showNav" />
    <AppBar v-else-if="showBar" />
    <RouterView />
    <p v-if="updating" class="notice updating-notice" role="status" data-test="updating">
      {{ t('updatingNotice') }}
    </p>
  </div>
</template>

<style scoped>
/* Unten mittig über dem Inhalt, damit er auf jeder Seite zu sehen ist. */
.updating-notice {
  position: fixed;
  left: 50%;
  bottom: var(--space-16);
  transform: translateX(-50%);
  width: min(40rem, calc(100% - 2 * var(--space-16)));
  margin: 0;
  box-shadow: 0 0.25rem 1rem rgb(0 0 0 / 15%);
  z-index: 10;
}
</style>
