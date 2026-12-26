<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppBar from './components/AppBar.vue';

const route = useRoute();
// Ohne Kopf: Erfassung (Ziffernblock muss ganz passen) sowie Koppeln und Anmelden.
const showBar = computed(() => route.matched.length > 0 && route.meta.bare !== true);
</script>

<template>
  <div class="app-shell">
    <AppBar v-if="showBar" />
    <RouterView />
  </div>
</template>
