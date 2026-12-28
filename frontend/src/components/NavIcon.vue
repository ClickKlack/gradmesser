<script setup lang="ts">
/**
 * Schlichte Strichsymbole für Navigationsknöpfe. Sie stehen immer neben dem Text
 * (SPEC 6.1: keine Symbole ohne Text) und erben die Textfarbe.
 */
export type NavIconName =
  | 'overview'
  | 'tables'
  | 'day'
  | 'month'
  | 'year'
  | 'records'
  | 'frost'
  | 'more'
  | 'settings'
  | 'history'
  | 'analysis'
  | 'months'
  | 'compare-years'
  | 'compare-periods'
  | 'seasons'
  | 'decades'
  | 'trend'
  | 'completeness'
  | 'station'
  | 'heatmap'
  | 'distribution'
  | 'add-device'
  | 'devices'
  | 'admin'
  | 'export'
  | 'excel'
  | 'print'
  | 'image'
  | 'about';

defineProps<{ name: NavIconName }>();
</script>

<template>
  <svg
    class="nav-icon"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
    :data-icon="name"
  >
    <template v-if="name === 'overview'">
      <rect x="3" y="3" width="7" height="9" rx="1.5" />
      <rect x="14" y="3" width="7" height="5" rx="1.5" />
      <rect x="14" y="12" width="7" height="9" rx="1.5" />
      <rect x="3" y="16" width="7" height="5" rx="1.5" />
    </template>
    <template v-else-if="name === 'tables'">
      <rect x="3" y="4" width="18" height="16" rx="2" />
      <path d="M3 9.5h18M3 15h18M9 4v16M15 4v16" />
    </template>
    <template v-else-if="name === 'day'">
      <rect x="3" y="5" width="18" height="16" rx="2" />
      <path d="M3 10h18M8 3v4M16 3v4" />
      <rect x="7" y="13" width="4" height="4" rx="0.5" fill="currentColor" />
    </template>
    <template v-else-if="name === 'month'">
      <rect x="3" y="5" width="18" height="16" rx="2" />
      <path d="M3 10h18M8 3v4M16 3v4M7 14h2M11 14h2M15 14h2M7 17.5h2M11 17.5h2" />
    </template>
    <template v-else-if="name === 'year'">
      <path d="M3 3v18h18" />
      <path d="M7 15l4-5 3 3 5-7" />
    </template>
    <template v-else-if="name === 'records'">
      <path d="M8 4h8v5a4 4 0 0 1-8 0z" />
      <path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 21h8M10 17h4" />
    </template>
    <template v-else-if="name === 'frost'">
      <path d="M8 4a2 2 0 0 1 4 0v10a4 4 0 1 1-4 0z" />
      <path d="M10 9v7" />
      <path d="M18 4v7M15 5.75l6 3.5M15 9.25l6-3.5" />
    </template>
    <template v-else-if="name === 'more'">
      <circle cx="5" cy="12" r="1.75" fill="currentColor" />
      <circle cx="12" cy="12" r="1.75" fill="currentColor" />
      <circle cx="19" cy="12" r="1.75" fill="currentColor" />
    </template>
    <template v-else-if="name === 'settings'">
      <path d="M4 6h9M19 6h1M4 12h3M13 12h7M4 18h11" />
      <circle cx="16" cy="6" r="2.5" />
      <circle cx="10" cy="12" r="2.5" />
      <circle cx="18" cy="18" r="2.5" />
    </template>
    <template v-else-if="name === 'history'">
      <path d="M9 6h12M9 12h12M9 18h12" />
      <circle cx="4.5" cy="6" r="1.25" fill="currentColor" />
      <circle cx="4.5" cy="12" r="1.25" fill="currentColor" />
      <circle cx="4.5" cy="18" r="1.25" fill="currentColor" />
    </template>
    <template v-else-if="name === 'analysis'">
      <path d="M3 21h18M6 21v-8M11 21V5M16 21v-11M21 21v-5" />
    </template>
    <template v-else-if="name === 'months'">
      <rect x="3" y="5" width="18" height="16" rx="2" />
      <path d="M3 10h18M8 3v4M16 3v4M7 15.5h9M13.5 13l2.5 2.5-2.5 2.5" />
    </template>
    <template v-else-if="name === 'compare-years'">
      <path d="M3 16l5-6 4 3 9-8" />
      <path d="M3 20l5-4 4 2 9-6" stroke-dasharray="2 3" />
    </template>
    <template v-else-if="name === 'compare-periods'">
      <path d="M3 8h7M3 5.5v5M10 5.5v5M14 16h7M14 13.5v5M21 13.5v5M12 3v18" />
    </template>
    <template v-else-if="name === 'seasons'">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 3v18M3 12h18" />
    </template>
    <template v-else-if="name === 'decades'">
      <rect x="4" y="3" width="16" height="5" rx="1" />
      <rect x="4" y="10" width="16" height="5" rx="1" />
      <rect x="4" y="17" width="16" height="4" rx="1" />
    </template>
    <template v-else-if="name === 'trend'">
      <path d="M3 17l6-6 4 4 8-8" />
      <path d="M15 7h6v6" />
    </template>
    <template v-else-if="name === 'completeness'">
      <rect x="3" y="3" width="18" height="18" rx="2" />
      <path d="M8 12l3 3 5-6" />
    </template>
    <template v-else-if="name === 'station'">
      <path d="M12 3v18" />
      <path d="M8 21h8" />
      <path d="M12 6l6-2v5l-6-1" />
      <circle cx="12" cy="13" r="2" />
    </template>
    <template v-else-if="name === 'heatmap'">
      <rect x="3" y="3" width="5" height="5" rx="1" fill="currentColor" />
      <rect x="9.5" y="3" width="5" height="5" rx="1" />
      <rect x="16" y="3" width="5" height="5" rx="1" fill="currentColor" />
      <rect x="3" y="9.5" width="5" height="5" rx="1" />
      <rect x="9.5" y="9.5" width="5" height="5" rx="1" fill="currentColor" />
      <rect x="16" y="9.5" width="5" height="5" rx="1" />
      <rect x="3" y="16" width="5" height="5" rx="1" fill="currentColor" />
      <rect x="9.5" y="16" width="5" height="5" rx="1" />
      <rect x="16" y="16" width="5" height="5" rx="1" fill="currentColor" />
    </template>
    <template v-else-if="name === 'distribution'">
      <path d="M12 3v4M12 17v4M9 3h6M9 21h6M7 12h10" />
      <rect x="7" y="7" width="10" height="10" rx="1" />
    </template>
    <template v-else-if="name === 'add-device'">
      <rect x="4" y="2" width="11" height="20" rx="2" />
      <path d="M8.5 18.5h2M19.5 8v6M16.5 11h6" />
    </template>
    <template v-else-if="name === 'devices'">
      <rect x="2" y="4" width="14" height="10" rx="1.5" />
      <path d="M6 18h6M9 14v4" />
      <rect x="17" y="8" width="5" height="12" rx="1" />
    </template>
    <template v-else-if="name === 'admin'">
      <path d="M12 3l8 3v6c0 4.5-3.5 7.5-8 9-4.5-1.5-8-4.5-8-9V6z" />
      <path d="M9 12l2 2 4-4" />
    </template>
    <template v-else-if="name === 'export'">
      <path d="M12 3v12M7 10l5 5 5-5" />
      <path d="M4 17v3h16v-3" />
    </template>
    <template v-else-if="name === 'excel'">
      <rect x="3" y="4" width="18" height="16" rx="1.5" />
      <path d="M3 9h18M3 14.5h18M9 4v16" />
    </template>
    <template v-else-if="name === 'print'">
      <path d="M7 8V3h10v5" />
      <rect x="3" y="8" width="18" height="9" rx="1.5" />
      <path d="M7 14h10v7H7z" />
    </template>
    <template v-else-if="name === 'image'">
      <rect x="3" y="4" width="18" height="16" rx="1.5" />
      <circle cx="8.5" cy="9.5" r="1.5" />
      <path d="M21 16l-5-5-8 9" />
    </template>
    <template v-else>
      <circle cx="12" cy="12" r="9" />
      <path d="M12 11v6M12 7.5v.5" />
    </template>
  </svg>
</template>

<style scoped>
.nav-icon {
  flex: none;
  width: 1.75rem;
  height: 1.75rem;
}
</style>
