import {toIso} from '../calendar/calendarData.js';

/**
 * Accueil — « En ce moment » : où en est la saison.
 *
 * Tiré de l'agenda de la commission (le même que la frise de saison) : les
 * périodes en cours aujourd'hui, puis les prochaines échéances. Rien à saisir
 * en plus : l'agenda tenu à jour suffit.
 */
const ICONS = [
    [/réunion|tirage|assembl|rendez/i, 'fa-users'],
    [/coupe|finale/i, 'fa-trophy'],
    [/report/i, 'fa-calendar-xmark'],
    [/vacances|férié|pont/i, 'fa-umbrella-beach'],
    [/inscription|désinscription/i, 'fa-pen-to-square'],
    [/championnat/i, 'fa-volleyball'],
];

export default {
    props: {
        /** Événements normalisés par `calendarData.adaptCalendarEvents()`. */
        events: {type: Array, default: () => []},
        loading: {type: Boolean, default: false},
        failed: {type: Boolean, default: false},
    },
    emits: ['retry'],
    template: `
      <section v-if="loading" class="card bg-base-100 border border-primary/30" data-testid="home-now-loading"
               aria-busy="true" aria-label="Chargement de l'agenda">
        <div class="card-body p-5 gap-4 md:flex-row md:items-start">
          <div class="flex-1">
            <p class="text-xs font-semibold uppercase tracking-wide text-primary mb-2">En ce moment</p>
            <div class="skeleton h-6 w-56"></div>
          </div>
          <div class="md:w-80 flex flex-col gap-2">
            <div class="skeleton h-3 w-16 mb-1"></div>
            <div class="skeleton h-4 w-full"></div>
            <div class="skeleton h-4 w-11/12"></div>
            <div class="skeleton h-4 w-4/5"></div>
            <div class="skeleton h-4 w-3/4"></div>
          </div>
        </div>
      </section>
      <div v-else-if="failed" role="alert" class="alert alert-soft text-sm" data-testid="home-now-failed">
        <i class="fas fa-circle-exclamation"/>
        <span>Impossible de charger l'agenda de la commission.</span>
        <button type="button" class="btn btn-sm btn-ghost text-primary" @click="$emit('retry')">Réessayer</button>
      </div>
      <section v-else-if="events.length" class="card bg-base-100 border border-primary/30" data-testid="home-now">
        <div class="card-body p-5 gap-4 md:flex-row md:items-start">
          <div class="flex-1 min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-primary mb-1">En ce moment</p>
            <template v-if="current.length">
              <div v-for="event in current" :key="event.id" class="mb-1" data-testid="home-now-current">
                <span class="text-xl font-semibold">{{ event.title }}</span>
                <span v-if="event.endDate !== event.startDate" class="text-sm text-base-content/60">
                  · jusqu'au {{ shortDate(event.endDate) }}
                </span>
                <span v-else-if="event.time" class="text-sm text-base-content/60">· {{ event.time }}</span>
              </div>
            </template>
            <p v-else class="text-xl font-semibold">Pas d'échéance en cours</p>
          </div>
          <div v-if="upcoming.length" class="md:w-80 shrink-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 mb-2">À venir</p>
            <ul class="flex flex-col gap-2 text-sm" data-testid="home-now-upcoming">
              <li v-for="event in upcoming" :key="event.id" class="flex items-start gap-2">
                <i class="fas w-4 mt-0.5 text-primary" :class="icon(event.title)"/>
                <span class="min-w-0">
                  <span class="font-medium tabular-nums whitespace-nowrap">{{ when(event) }}</span>
                  · {{ event.title }}
                </span>
              </li>
            </ul>
          </div>
        </div>
      </section>
    `,
    computed: {
        today() {
            return toIso(new Date());
        },
        current() {
            return this.events
                .filter((e) => e.startDate <= this.today && this.today <= e.endDate)
                .sort((a, b) => a.endDate.localeCompare(b.endDate));
        },
        upcoming() {
            return this.events
                .filter((e) => e.startDate > this.today)
                .sort((a, b) => (a.startDate + (a.time || '')).localeCompare(b.startDate + (b.time || '')))
                .slice(0, 4);
        },
    },
    methods: {
        shortDate(iso) {
            return new Date(iso + 'T00:00:00').toLocaleDateString('fr-FR', {day: 'numeric', month: 'short'});
        },
        when(event) {
            if (event.endDate !== event.startDate) {
                return this.shortDate(event.startDate) + ' → ' + this.shortDate(event.endDate);
            }
            return this.shortDate(event.startDate) + (event.time ? ' ' + event.time : '');
        },
        icon(title) {
            const found = ICONS.find(([pattern]) => pattern.test(title));
            return found ? found[1] : 'fa-calendar-day';
        },
    },
};
