import { mount } from '@vue/test-utils';
import type { Component } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../../src/router';

/** Bindet eine Ansicht mit echtem Router ein, damit RouterLink auflöst. */
export async function mountWithRouter(component: Component, path = '/') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  const wrapper = mount(component, { global: { plugins: [router] } });
  return { wrapper, router };
}
