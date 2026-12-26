import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { defineComponent } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import App from '../src/App.vue';

const Blank = defineComponent({ template: '<main class="page">Seite</main>' });

async function render(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: Blank },
      { path: '/tables', component: Blank },
      { path: '/capture', component: Blank, meta: { bare: true } },
    ],
  });
  await router.push(path);
  const wrapper = mount(App, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

enableAutoUnmount(afterEach);

describe('App-Kopf', () => {
  it('zeigt auf jeder Seite Symbol, Name und Einstellungen', async () => {
    const { wrapper } = await render('/tables');
    const home = wrapper.get('[data-test="app-home"]');

    expect(home.attributes('href')).toBe('/');
    expect(home.get('.app-name').text()).toBe('Gradmesser');
    expect(home.get('.app-subtitle').text()).toBe('Temperaturen seit 1979');
    expect(home.find('svg[aria-hidden="true"]').exists()).toBe(true);
    expect(wrapper.get('[data-test="app-settings"]').attributes('href')).toBe('/settings');
    expect(wrapper.text()).toContain('Seite');
  });

  it('führt von überall zur Startseite', async () => {
    const { wrapper, router } = await render('/tables');

    await wrapper.get('[data-test="app-home"]').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.path).toBe('/');
  });

  it('fehlt, wo die Seite den ganzen Platz braucht', async () => {
    const { wrapper } = await render('/capture');

    expect(wrapper.find('[data-test="app-home"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('Seite');
  });

  it('ist in den echten Routen bei Erfassung, Koppeln und Anmeldung aus', async () => {
    const { routes } = await import('../src/router');
    const bare = routes.filter((route) => route.meta?.bare === true).map((route) => route.name);

    expect(bare).toEqual(['capture', 'pair', 'login']);
  });
});

describe('App-Kopf mit Untertitel', () => {
  it('zeigt den Untertitel aus der Sitzung', async () => {
    const { setSession, resetSession } = await import('../src/session');
    localStorage.clear();
    setSession({
      user: { display_name: 'Vater', role: 'recorder' },
      device: { id: 1, label: 'Handy' },
      app: { subtitle: 'Ein Temperaturarchiv' },
    });
    const { wrapper } = await render('/tables');

    expect(wrapper.get('.app-subtitle').text()).toBe('Ein Temperaturarchiv');
    resetSession();
    localStorage.clear();
  });
});
