<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppBar from './components/AppBar.vue';
import SideNav from './components/SideNav.vue';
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
  </div>
</template>
