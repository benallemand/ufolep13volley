import { adaptCalendarEvents, currentSeason } from '../calendar/calendarData.js';
// Imports directs, et non plus asynchrones : les blocs arrivent avec la page,
// au lieu de télécharger chacun leur fichier une fois la home affichée.
import HomeNow from './HomeNow.js';
import HomeMatches from './HomeMatches.js';
import PublicRegistrations from './PublicRegistrations.js';
import News from '../table/News.js';
import Photos from '../carousel/Photos.js';
import SeasonTimeline from '../calendar/SeasonTimeline.js';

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
        'home-now': HomeNow,
        'home-matches': HomeMatches,
        'public-registrations': PublicRegistrations,
        'news': News,
        'photos': Photos,
        // Timeline de saison depuis #290, en remplacement d'AnnualCalendar.js :
        // l'agenda est fait de periodes longues, qui noyaient les grilles
        // mensuelles du composant precedent.
        'season-timeline': SeasonTimeline,
    },
    template: `
      <div class="w-full max-w-6xl mx-auto flex flex-col gap-8 px-2 py-6">
        <home-now :events="importantEvents" :loading="eventsLoading" :failed="eventsFailed" @retry="fetch"/>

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
        <season-timeline :events="importantEvents" :season="currentSeason" compact
                         :loading="eventsLoading" :failed="eventsFailed" @retry="fetch"/>
        <photos/>
      </div>
    `,
    data() {
        return {
            shortcuts: SHORTCUTS,
            // Alimente depuis la base (issue #253) : ces evenements etaient
            // codes en dur ici, toute retouche demandait un deploiement.
            importantEvents: [],
            eventsLoading: true,
            eventsFailed: false,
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
            this.eventsLoading = true;
            this.eventsFailed = false;
            axios
                .get(this.fetchUrl, { params: { season: this.currentSeason } })
                .then((response) => {
                    const rows = Array.isArray(response.data) ? response.data : [];
                    this.importantEvents = adaptCalendarEvents(rows);
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement du calendrier:", error);
                    this.eventsFailed = true;
                })
                .finally(() => {
                    this.eventsLoading = false;
                });
        }
    },
    created() {
        this.fetch();
    }
};
