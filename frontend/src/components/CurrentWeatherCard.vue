<script setup lang="ts">
import { computed } from 'vue';
import type { CurrentWeather } from '../api/current-weather';
import { formatClockTime, formatDayMonthShort, formatTenths } from '../format';
import { t } from '../i18n';
import { weatherCode } from '../weather-codes';
import WeatherIcon from './WeatherIcon.vue';

/**
 * Aktuelles Wetter der Station auf der Startseite (SPEC 7.5). Steht bewusst nicht
 * in der Erfassung, damit der Stationswert die Ablesung nicht beeinflusst.
 */
const props = defineProps<{ weather: CurrentWeather }>();

const title = computed(() =>
  props.weather.station_name === null
    ? t('stationSeriesNameless')
    : t('stationSeriesName', { name: props.weather.station_name }),
);
const condition = computed(() => {
  const report = props.weather.weather;
  const code = report === null ? null : weatherCode(report.code);
  return report === null || code === null ? null : { ...code, night: !report.is_day };
});
const period = computed(() => props.weather.period);
const from = computed(() => (period.value === null ? '' : formatDayMonthShort(period.value.from)));
// Stand ist die Temperatur; ohne sie die Wettermeldung.
const stamp = computed(
  () => props.weather.temperature?.measured_at ?? props.weather.weather?.observed_at ?? null,
);
const hasValues = computed(
  () => props.weather.temperature !== null || period.value !== null || condition.value !== null,
);
</script>

<template>
  <section v-if="hasValues" class="card stack" data-test="current-weather">
    <h2 class="section-title">{{ title }}</h2>
    <p v-if="condition" class="condition" data-test="weather-condition">
      <WeatherIcon :name="condition.icon" :night="condition.night" />
      <span>{{ t(condition.text) }}</span>
    </p>
    <dl class="weather-values">
      <div v-if="weather.temperature" data-test="weather-now">
        <dt>{{ t('currentWeatherNow') }}</dt>
        <dd class="weather-now">{{ formatTenths(weather.temperature.tenths) }}</dd>
      </div>
      <div v-if="period && period.min_tenths !== null" data-test="weather-min">
        <dt>{{ t('currentWeatherMin', { date: from }) }}</dt>
        <dd>{{ formatTenths(period.min_tenths) }}</dd>
      </div>
      <div v-if="period && period.max_tenths !== null" data-test="weather-max">
        <dt>{{ t('currentWeatherMax', { date: from }) }}</dt>
        <dd>{{ formatTenths(period.max_tenths) }}</dd>
      </div>
    </dl>
    <p v-if="stamp" data-test="weather-stamp">
      {{ t('currentWeatherAt', { time: formatClockTime(stamp) }) }}
    </p>
    <p class="weather-source">{{ t('stationComparisonSource') }}</p>
  </section>
</template>

<style scoped>
.condition {
  display: flex;
  align-items: center;
  gap: var(--space-12);
  margin: 0;
  font-size: 1.5rem;
  font-weight: 700;
}

.weather-values {
  display: grid;
  gap: var(--space-8);
  margin: 0;
}

.weather-values div {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: var(--space-16);
}

.weather-values dd {
  margin: 0;
  font-size: 1.5rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.weather-values .weather-now {
  font-size: 2.5rem;
  line-height: 1.1;
}

/* Quelle wie unter Diagrammen: kursiv und so klein, wie Beschriftungen sein dürfen. */
.weather-source {
  font-size: 1.125rem;
  font-style: italic;
}
</style>
