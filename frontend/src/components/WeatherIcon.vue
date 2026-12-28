<script setup lang="ts">
import type { WeatherIconName } from '../weather-codes';

/**
 * Wettersymbol als Strichzeichnung. Es steht immer neben dem Text des Wettercodes
 * (SPEC 6.1: keine Symbole ohne Text) und erbt die Textfarbe. Nachts zeigt es bei
 * klarem oder heiterem Himmel den Mond statt der Sonne.
 */
defineProps<{ name: WeatherIconName; night: boolean }>();
</script>

<template>
  <svg
    class="weather-icon"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.75"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
    :data-icon="name"
    :data-night="night ? 'true' : 'false'"
  >
    <template v-if="name === 'clear'">
      <path v-if="night" d="M19 14.5A7.5 7.5 0 1 1 9.5 5a6 6 0 0 0 9.5 9.5z" />
      <template v-else>
        <circle cx="12" cy="12" r="4" />
        <path
          d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"
        />
      </template>
    </template>
    <template v-else-if="name === 'partly'">
      <path v-if="night" d="M12 8.5A4.5 4.5 0 1 1 6.5 3a3.6 3.6 0 0 0 5.5 5.5z" />
      <template v-else>
        <circle cx="8" cy="8" r="3" />
        <path d="M8 2v1.2M2 8h1.2M3.8 3.8l.9.9M12.2 3.8l-.9.9M3.8 12.2l.9-.9" />
      </template>
      <path d="M10 20.5h8a3.5 3.5 0 0 0 .4-7A5 5 0 0 0 8.8 14.9a2.8 2.8 0 0 0 1.2 5.6z" />
    </template>
    <template v-else-if="name === 'cloudy'">
      <path d="M6.5 19h11a4.5 4.5 0 0 0 .6-8.96A6.5 6.5 0 0 0 5.6 11.6 3.75 3.75 0 0 0 6.5 19z" />
    </template>
    <template v-else-if="name === 'overcast'">
      <path d="M8.5 8.2A5.5 5.5 0 0 1 18.8 9.5 3.6 3.6 0 0 1 21.5 13" />
      <path d="M5.5 20.5h10a4 4 0 0 0 .5-7.97A5.8 5.8 0 0 0 4.8 13.6 3.4 3.4 0 0 0 5.5 20.5z" />
    </template>
    <template v-else-if="name === 'fog'">
      <path d="M7 11h10.5a3.5 3.5 0 0 0 .3-7A5.5 5.5 0 0 0 7 5.5 2.8 2.8 0 0 0 7 11z" />
      <path d="M3 15h18M5 18.5h14M7 22h10" />
    </template>
    <template v-else-if="name === 'wind'">
      <path d="M3 8h10a3 3 0 1 0-3-3M3 12h15a3 3 0 1 1-3 3M3 16h7" />
    </template>
    <template v-else>
      <path d="M6.5 15h11a4 4 0 0 0 .5-7.97A6 6 0 0 0 6.2 8.1 3.5 3.5 0 0 0 6.5 15z" />
      <path v-if="name === 'rain'" d="M8 18l-1 3M12 18l-1 3M16 18l-1 3" />
      <template v-else-if="name === 'sleet'">
        <path d="M8 18l-1 3M16 18l-1 3" />
        <circle cx="11.5" cy="20" r="0.6" fill="currentColor" />
      </template>
      <template v-else-if="name === 'snow'">
        <circle cx="8" cy="18.5" r="0.6" fill="currentColor" />
        <circle cx="12" cy="20.5" r="0.6" fill="currentColor" />
        <circle cx="16" cy="18.5" r="0.6" fill="currentColor" />
      </template>
      <path v-else d="M12.5 15l-2 3.5h3l-2 3.5" />
    </template>
  </svg>
</template>

<style scoped>
.weather-icon {
  flex: none;
  width: 3rem;
  height: 3rem;
}
</style>
