/**
 * Accueil — matchs, en trois onglets : du jour, derniers résultats, semaine.
 *
 * Remplace l'encart « Matchs du jour » (#230), qui disparaissait les jours
 * sans match : la home montrait alors seulement des inscriptions et un agenda.
 * L'onglet du jour n'existe que s'il y a des matchs aujourd'hui, et il est
 * alors ouvert par défaut, avec son lien vers le live score.
 *
 * Endpoints publics : matchmgr/getMatchesOfTheDay, getLastResultsSummary
 * (six derniers résultats, colonnes affichées seulement), getWeekMatches.
 * Chaque onglet a son squelette pendant le chargement, et un « Réessayer »
 * en cas d'échec.
 */
const LIMIT = 6;

export default {
    template: `
      <section class="w-full" data-testid="home-matches">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
          <h2 class="text-xl font-semibold text-primary">Matchs</h2>
          <div role="tablist" class="tabs tabs-box tabs-sm">
            <button v-for="t in tabs" :key="t.key" type="button" role="tab" class="tab"
                    :class="{ 'tab-active': tab === t.key }" :aria-selected="tab === t.key"
                    :data-testid="'home-matches-tab-' + t.key" @click="tab = t.key">{{ t.label }}</button>
          </div>
        </div>

        <div v-if="tab === 'today'" class="flex flex-col gap-2">
          <a v-for="match in today" :key="match.id_match"
             :href="$url('/live.html?id_match=' + match.code_match)"
             class="card bg-base-100 border border-base-300 hover:border-base-content/30 transition-colors">
            <div class="card-body p-3 gap-1">
              <div class="flex items-center justify-between gap-2 text-xs text-base-content/60">
                <span>{{ match.libelle_competition }}<template v-if="match.division"> · D{{ match.division }}</template></span>
                <span class="font-mono tabular-nums">{{ hour(match.heure_reception) }}</span>
              </div>
              <div class="flex items-center gap-2 font-semibold">
                <span class="flex-1 text-right truncate">{{ match.equipe_dom }}</span>
                <span v-if="match.is_match_score_filled == 1" class="font-mono tabular-nums text-primary">{{ match.score_equipe_dom }} - {{ match.score_equipe_ext }}</span>
                <span v-else class="opacity-50">vs</span>
                <span class="flex-1 truncate">{{ match.equipe_ext }}</span>
              </div>
              <div class="flex items-center justify-between gap-2 text-xs text-base-content/60">
                <span class="truncate"><i class="fas fa-location-dot mr-1"/>{{ match.gymnasium }}</span>
                <span class="text-primary font-semibold shrink-0"><i class="fas fa-circle-play mr-1"/>Live score</span>
              </div>
            </div>
          </a>
        </div>

        <div v-else class="card bg-base-100 border border-base-300">
          <ul v-if="state[tab] === 'loading'" class="divide-y divide-base-200" aria-busy="true"
              aria-label="Chargement des matchs" data-testid="home-matches-loading">
            <li v-for="n in 4" :key="n" class="px-4 py-3 flex flex-col gap-1.5">
              <div class="skeleton h-4" :class="n % 2 ? 'w-4/5' : 'w-3/4'"></div>
              <div class="skeleton h-3 w-2/5"></div>
            </li>
          </ul>
          <div v-else-if="state[tab] === 'failed'" role="alert" class="flex flex-wrap items-center gap-2 px-4 py-5 text-sm"
               data-testid="home-matches-failed">
            <i class="fas fa-circle-exclamation text-base-content/60"/>
            <span>Impossible de charger les matchs.</span>
            <button type="button" class="btn btn-sm btn-ghost text-primary" @click="load(tab)">Réessayer</button>
          </div>
          <ul v-else class="divide-y divide-base-200">
            <li v-for="match in rows" :key="match.id_match">
              <a :href="$url('/match.html?id_match=' + match.id_match)"
                 class="flex items-center gap-3 px-4 py-2.5 hover:bg-base-200/60" data-testid="home-match-row">
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2">
                    <span class="truncate" :class="{ 'font-semibold': won(match, 'dom') }">{{ match.equipe_dom }}</span>
                    <span v-if="played(match)" class="font-mono tabular-nums shrink-0">
                      <span :class="{ 'font-bold': won(match, 'dom') }">{{ match.score_equipe_dom }}</span>–<span :class="{ 'font-bold': won(match, 'ext') }">{{ match.score_equipe_ext }}</span>
                    </span>
                    <span v-else class="text-base-content/50 shrink-0">vs</span>
                    <span class="truncate" :class="{ 'font-semibold': won(match, 'ext') }">{{ match.equipe_ext }}</span>
                  </div>
                  <div class="text-xs text-base-content/60 truncate">
                    {{ match.libelle_competition }}<template v-if="match.division"> · D{{ match.division }}</template>
                    · {{ day(match) }}<template v-if="!played(match) && match.gymnasium"> · {{ match.gymnasium }}</template>
                  </div>
                </div>
                <i class="fas fa-chevron-right text-xs text-base-content/40"/>
              </a>
            </li>
          </ul>
          <p v-if="state[tab] === 'done' && !rows.length" class="text-sm text-center text-base-content/60 py-6">
            {{ tab === 'last' ? 'Aucun résultat ces dix derniers jours.' : 'Plus aucun match cette semaine.' }}
          </p>
          <router-link :to="tab === 'last' ? '/last-results' : '/week-matchs'"
                       class="block text-sm text-primary px-4 py-2 border-t border-base-200 hover:underline">
            {{ tab === 'last' ? 'Tous les derniers résultats' : 'Tous les matchs de la semaine' }}
            <i class="fas fa-arrow-right text-xs ml-1"/>
          </router-link>
        </div>
      </section>
    `,
    data() {
        return {
            tab: 'last',
            // 'loading' | 'done' | 'failed', par source
            state: {today: 'loading', last: 'loading', week: 'loading'},
            today: [],
            last: [],
            week: [],
        };
    },
    computed: {
        tabs() {
            const tabs = [];
            if (this.today.length) {
                tabs.push({key: 'today', label: 'Matchs du jour'});
            }
            tabs.push({key: 'last', label: 'Derniers résultats'});
            tabs.push({key: 'week', label: 'Cette semaine'});
            return tabs;
        },
        rows() {
            if (this.tab === 'last') {
                return this.last.slice(0, LIMIT);
            }
            // la semaine : seulement ce qui reste à jouer, dans l'ordre
            const todayKey = this.key({date_reception: new Date().toLocaleDateString('fr-FR')});
            return this.week
                .filter((m) => this.key(m) >= todayKey)
                .sort((a, b) => (this.key(a) + (a.heure_reception || '')).localeCompare(this.key(b) + (b.heure_reception || '')))
                .slice(0, LIMIT);
        },
    },
    methods: {
        load(source) {
            const urls = {
                today: '/rest/action.php/matchmgr/getMatchesOfTheDay',
                last: '/rest/action.php/matchmgr/getLastResultsSummary',
                week: '/rest/action.php/matchmgr/getWeekMatches',
            };
            this.state[source] = 'loading';
            axios.get(urls[source]).then((r) => {
                this[source] = this.list(r);
                this.state[source] = 'done';
                if (source === 'today' && this.today.length) {
                    this.tab = 'today';
                }
            }).catch(() => {
                this.state[source] = 'failed';
            });
        },
        list(response) {
            return Array.isArray(response.data) ? response.data : [];
        },
        /** 'jj/mm/aaaa' -> 'aaaammjj', pour trier et comparer. */
        key(match) {
            const [d, m, y] = String(match.date_reception || '').split('/');
            return (y || '') + (m || '') + (d || '');
        },
        played(match) {
            return Number(match.score_equipe_dom) > 0 || Number(match.score_equipe_ext) > 0;
        },
        won(match, side) {
            if (!this.played(match)) {
                return false;
            }
            const dom = Number(match.score_equipe_dom);
            const ext = Number(match.score_equipe_ext);
            return side === 'dom' ? dom > ext : ext > dom;
        },
        hour(value) {
            return value ? String(value).slice(0, 5) : '';
        },
        day(match) {
            const [d, m, y] = String(match.date_reception || '').split('/');
            if (!y) {
                return '';
            }
            const label = new Date(`${y}-${m}-${d}T00:00:00`).toLocaleDateString('fr-FR', {weekday: 'short', day: 'numeric', month: 'short'});
            return label + (match.heure_reception && !this.played(match) ? ' ' + this.hour(match.heure_reception) : '');
        },
    },
    created() {
        this.load('today');
        this.load('last');
        this.load('week');
    },
};
