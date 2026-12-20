import { defineAsyncComponent } from 'vue';
import { adaptCalendarEvents, currentSeason } from '../calendar/calendarData.js';

/**
 * Page d'accueil.
 *
 * Ordre pensé pour la question du visiteur, « où en est la saison, et
 * qu'est-ce qui me concerne ? » : la période en cours et les prochaines
 * échéances, des accès directs, les matchs et les nouvelles côte à côte, puis
 * les inscriptions (seulement pendant une campagne), la frise resserrée sur
 * trois mois et les photos.
 */
const SHORTCUTS = [
    { to: '/week-matchs', icon: 'fa-calendar-week', label: 'Matchs', hint: 'de la semaine' },
    { to: '/last-results', icon: 'fa-flag-checkered', label: 'Résultats', hint: '10 derniers jours' },
    { to: '/gymnasiums', icon: 'fa-map', label: 'Gymnases', hint: 'carte et adresses' },
    { to: '/teams', icon: 'fa-address-book', label: 'Annuaire', hint: 'équipes et clubs' },
    { to: '/ufolep-rules', icon: 'fa-book', label: 'Règlement', hint: 'UFOLEP 13' },
    { to: '/contact', icon: 'fa-envelope', label: 'Contact', hint: 'la commission' },
];

export default {
    components: {
        'home-now': defineAsyncComponent(() => import('./HomeNow.js')),
        'home-matches': defineAsyncComponent(() => import('./HomeMatches.js')),
        'public-registrations': defineAsyncComponent(() => import('./PublicRegistrations.js')),
        'news': defineAsyncComponent(() => import('../table/News.js')),
        'photos': defineAsyncComponent(() => import('../carousel/Photos.js')),
        // Timeline de saison depuis #290, en remplacement d'AnnualCalendar.js :
        // l'agenda est fait de periodes longues, qui noyaient les grilles
        // mensuelles du composant precedent.
        'season-timeline': defineAsyncComponent(() => import('../calendar/SeasonTimeline.js')),
    },
    template: `
      <div class="w-full max-w-6xl mx-auto flex flex-col gap-8 px-2 py-6">
        <home-now :events="importantEvents"/>

        <nav aria-label="Accès rapides" class="grid grid-cols-3 sm:grid-cols-6 gap-2" data-testid="home-shortcuts">
          <router-link v-for="s in shortcuts" :key="s.to" :to="s.to"
                       class="card bg-base-100 border border-base-300 hover:border-primary/50 transition-colors">
            <div class="card-body p-3 gap-0.5 items-start">
              <i class="fas text-xl text-primary mb-1" :class="s.icon"/>
              <span class="font-semibold text-sm">{{ s.label }}</span>
              <span class="text-xs text-base-content/60 max-sm:hidden">{{ s.hint }}</span>
            </div>
          </router-link>
        </nav>

        <div class="grid gap-8 lg:grid-cols-2 items-start">
          <home-matches/>
          <news :limit="3"/>
        </div>

        <public-registrations/>
        <season-timeline :events="importantEvents" :season="currentSeason" compact/>
        <photos/>
      </div>
    `,
    data() {
        return {
            shortcuts: SHORTCUTS,
            // Alimente depuis la base (issue #253) : ces evenements etaient
            // codes en dur ici, toute retouche demandait un deploiement.
            importantEvents: [],
            fetchUrl: "/rest/action.php/calendarevents/getCalendarEvents"
        };
    },
    computed: {
        currentSeason() {
            // Regle partagee avec le back (CalendarEvents::getCurrentSeason) :
            // de janvier a juin, la saison affichee est celle ouverte en
            // septembre de l'annee precedente.
            return currentSeason();
        }
    },
    methods: {
        fetch() {
            axios
                .get(this.fetchUrl, { params: { season: this.currentSeason } })
                .then((response) => {
                    const rows = Array.isArray(response.data) ? response.data : [];
                    this.importantEvents = adaptCalendarEvents(rows);
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement du calendrier:", error);
                });
        }
    },
    created() {
        this.fetch();
    }
};
