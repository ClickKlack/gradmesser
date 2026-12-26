<script setup lang="ts">
import { useRouter } from 'vue-router';
import { goBack } from '../go-back';
import { t } from '../i18n';

const props = withDefaults(
  defineProps<{ title: string; backTo: string; followHistory?: boolean }>(),
  { followHistory: false },
);
const router = useRouter();
// Eigener Klick statt RouterLink-Navigation, damit „Zurück“ dem Verlauf folgen kann.
function back(event: MouseEvent, navigate: (event: MouseEvent) => unknown): void {
  if (props.followHistory) {
    event.preventDefault();
    void goBack(router, props.backTo);
  } else {
    void navigate(event);
  }
}
</script>

<template>
  <header class="page-header">
    <RouterLink v-slot="{ href, navigate }" :to="backTo" custom>
      <a :href="href" class="button button--small" @click="back($event, navigate)">
        {{ t('back') }}
      </a>
    </RouterLink>
    <h1 class="page-title">{{ title }}</h1>
  </header>
</template>

<style scoped>
.page-header {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: var(--space-16);
}
</style>
