import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import App from '../src/App.vue';
import { updating } from '../src/updating';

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

let wide = false;
beforeEach(() => {
  wide = false;
  vi.stubGlobal('matchMedia', () => ({
    matches: wide,
    addEventListener: () => undefined,
    removeEventListener: () => undefined,
  }));
});
afterEach(() => vi.unstubAllGlobals());

describe('App-Kopf', () => {
  it('zeigt auf jeder Seite Symbol, Name und Einstellungen', async () => {
    const { wrapper } = await render('/tables');
    const home = wrapper.get('[data-test="app-home"]');

    expect(home.attributes('href')).toBe('/');
    expect(home.get('.app-name').text()).toBe('Gradmesser');
    expect(home.get('.app-subtitle').text()).toBe('Temperaturen seit 1979');
    expect(home.find('svg[aria-hidden="true"]').exists()).toBe(true);
    expect(wrapper.get('[data-test="app-settings"]').attributes('href')).toBe('/settings');
    const settings = wrapper.get('[data-test="app-settings"]');
    expect(settings.get('svg').attributes('data-icon')).toBe('settings');
    expect(settings.text()).toBe('');
    expect(settings.attributes('aria-label')).toBe('Einstellungen');
    expect(settings.attributes('title')).toBe('Einstellungen');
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

describe('Navigation am Desktop', () => {
  beforeEach(() => {
    wide = true;
  });

  it('ersetzt den Kopf durch beschriftete Knöpfe links', async () => {
    const { wrapper } = await render('/tables');
    const nav = wrapper.get('nav.side-nav');

    expect(wrapper.find('[data-test="app-home"]').exists()).toBe(false);
    expect(wrapper.classes()).toContain('app-shell--nav');
    expect(nav.attributes('aria-label')).toBe('Ansichten');
    expect(nav.findAll('.nav-link').map((link) => link.text())).toEqual([
      'Übersicht',
      'Zahlentabellen',
      'Ein Tag',
      'Dieser Monat',
      'Dieses Jahr',
      'Rekorde',
      'Frost und Hitze',
      'Mehr Auswertungen',
      'Einstellungen',
      'Über Gradmesser',
    ]);
    expect(nav.get('.nav-name').text()).toBe('Gradmesser');
    expect(nav.get('.nav-subtitle').text()).toBe('Temperaturen seit 1979');
    expect(wrapper.text()).toContain('Seite');
  });

  it('setzt vor jeden Text ein passendes Symbol, das Bildschirmleser übergehen', async () => {
    const { wrapper } = await render('/tables');
    const icons = wrapper.findAll('.nav-link').map((link) => link.get('svg'));

    expect(icons.map((icon) => icon.attributes('data-icon'))).toEqual([
      'overview',
      'tables',
      'day',
      'month',
      'year',
      'records',
      'frost',
      'more',
      'settings',
      'about',
    ]);
    expect(icons.every((icon) => icon.attributes('aria-hidden') === 'true')).toBe(true);
    expect(icons.every((icon) => icon.element.childElementCount > 0)).toBe(true);
  });

  it('hebt die gewählte Ansicht hervor', async () => {
    const { wrapper } = await render('/tables');

    expect(wrapper.get('[data-test="nav-tables"]').classes()).toContain('router-link-active');
    expect(wrapper.get('[data-test="nav-overview"]').classes()).not.toContain('router-link-active');
  });

  it('nennt die Version unter „Über Gradmesser“', async () => {
    const { wrapper } = await render('/');

    expect(wrapper.get('[data-test="nav-about"]').attributes('href')).toBe('/about');
    expect(wrapper.get('[data-test="nav-version"]').text()).toBe('Version dev');
  });

  it('führt zu Monat und Jahr von heute', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-31T23:30:00Z'));
    const { wrapper } = await render('/');
    vi.useRealTimers();

    // In Berlin ist es schon der 1. Januar 2027.
    expect(wrapper.get('[data-test="nav-this-month"]').attributes('href')).toBe('/month/2027-01');
    expect(wrapper.get('[data-test="nav-this-year"]').attributes('href')).toBe('/year/2027');
  });

  it('fehlt auch am Desktop bei der Erfassung', async () => {
    const { wrapper } = await render('/capture');

    expect(wrapper.find('nav.side-nav').exists()).toBe(false);
    expect(wrapper.classes()).not.toContain('app-shell--nav');
  });
});

describe('Hinweis während eines Deployments', () => {
  afterEach(() => {
    updating.value = false;
  });

  it('erscheint auf jeder Seite, solange der Server aktualisiert wird', async () => {
    const { wrapper } = await render('/capture');
    expect(wrapper.find('[data-test="updating"]').exists()).toBe(false);

    updating.value = true;
    await flushPromises();

    const notice = wrapper.get('[data-test="updating"]');
    expect(notice.attributes('role')).toBe('status');
    expect(notice.text()).toBe(
      'Gradmesser wird gerade aktualisiert. Eintragen geht weiter, die Werte werden danach übertragen.',
    );
  });
});
