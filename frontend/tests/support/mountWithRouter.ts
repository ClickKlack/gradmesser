import { mount } from '@vue/test-utils';
import type { Component } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../../src/router';

/**
 * Bindet eine Ansicht mit echtem Router ein, damit RouterLink auflöst. Mit
 * attach hängt sie im Dokument, damit Ereignisse bis zum document aufsteigen.
 */
export async function mountWithRouter(component: Component, path = '/', attach = false) {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  const wrapper = mount(component, {
    global: { plugins: [router] },
    ...(attach ? { attachTo: document.body } : {}),
  });
  return { wrapper, router };
}
