import {
  createRouter,
  createWebHistory,
  type RouteLocationNormalized,
  type RouteLocationRaw,
  type Router,
  type RouteRecordRaw,
} from 'vue-router';
import type { Session } from './api/session';
import { ensureSessionLoaded } from './session';
import AboutView from './views/AboutView.vue';
import AddDeviceView from './views/AddDeviceView.vue';
import AdminView from './views/AdminView.vue';
import CaptureView from './views/CaptureView.vue';
import DayView from './views/DayView.vue';
import DevicesView from './views/DevicesView.vue';
import HistoryView from './views/HistoryView.vue';
import HomeView from './views/HomeView.vue';
import LoginView from './views/LoginView.vue';
import MonthView from './views/MonthView.vue';
import PairView from './views/PairView.vue';
import SettingsView from './views/SettingsView.vue';
import YearView from './views/YearView.vue';

declare module 'vue-router' {
  interface RouteMeta {
    /** Ohne Anmeldung erreichbar. */
    public?: boolean;
    /** Nur für den Admin. */
    admin?: boolean;
  }
}

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', component: HomeView },
  { path: '/settings', name: 'settings', component: SettingsView },
  { path: '/about', name: 'about', component: AboutView },
  { path: '/devices', name: 'devices', component: DevicesView },
  {
    path: '/capture/:date(\\d{4}-\\d{2}-\\d{2})',
    name: 'capture',
    component: CaptureView,
    props: true,
  },
  { path: '/history', name: 'history', component: HistoryView },
  {
    path: '/day/:date(\\d{4}-\\d{2}-\\d{2})',
    name: 'day',
    component: DayView,
    props: true,
  },
  {
    path: '/month/:month(\\d{4}-\\d{2})',
    name: 'month',
    component: MonthView,
    props: true,
  },
  { path: '/year/:year(\\d{4})', name: 'year', component: YearView, props: true },
  { path: '/devices/add', name: 'add-device', component: AddDeviceView },
  { path: '/pair', name: 'pair', component: PairView, meta: { public: true } },
  { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
  { path: '/admin', name: 'admin', component: AdminView, meta: { admin: true } },
  // Unbekannte Adressen führen zur Startseite statt auf eine leere Seite.
  { path: '/:pathMatch(.*)*', redirect: '/' },
];

/**
 * Entscheidet, wohin eine Navigation führt (SPEC 2: alles nur nach Anmeldung).
 * Ist der Server nicht erreichbar, bleibt die Seite offen; sie meldet das selbst.
 */
export async function guard(
  to: RouteLocationNormalized,
  loadSession: () => Promise<Session | null>,
): Promise<true | RouteLocationRaw> {
  let session: Session | null;
  try {
    session = await loadSession();
  } catch {
    return true;
  }
  if (session === null) {
    // Das Fragment mit dem Code aus dem QR-Code geht beim Umleiten nicht verloren.
    return to.meta.public ? true : { name: 'pair', hash: to.hash };
  }
  if (to.name === 'pair' || to.name === 'login') {
    return session.user.role === 'admin' ? { name: 'admin' } : { name: 'home' };
  }
  if (to.meta.admin && session.user.role !== 'admin') {
    return { name: 'home' };
  }
  return true;
}

export function installGuard(
  target: Router,
  loadSession: () => Promise<Session | null> = () => ensureSessionLoaded(),
): Router {
  target.beforeEach((to) => guard(to, loadSession));
  return target;
}

export const router = installGuard(
  createRouter({
    history: createWebHistory(),
    routes,
  }),
);
