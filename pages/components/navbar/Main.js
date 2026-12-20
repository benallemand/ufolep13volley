import {defineAsyncComponent} from 'vue';

const CUPS = [
    {code_competition: 'c', code_competition_finals: 'cf', draw: '/cup-draw/m', libelle: 'Coupe Isoardi'},
    {code_competition: 'kh', code_competition_finals: 'kf', draw: '/cup-draw-kh', libelle: 'Coupe Khoury Hanna'},
];

/**
 * Barre de navigation du site public.
 *
 * À gauche, les mêmes rubriques pour tout le monde (Championnats, Coupes,
 * Matchs, Infos), en panneaux à colonnes plutôt qu'en sous-menus imbriqués.
 * À droite, ce qui dépend du profil : « Connexion » pour un visiteur, sinon
 * un seul bouton de compte (`AccountMenu`). Un compte qui agit à la place
 * d'une équipe voit le bandeau `ActingAsBanner` au-dessus.
 */
export default {
    components: {
        'account-menu': defineAsyncComponent(() => import('./AccountMenu.js')),
        'acting-as-banner': defineAsyncComponent(() => import('./ActingAsBanner.js')),
    },
    template: `
      <div class="bg-base-100 border-b border-base-content/10">
        <acting-as-banner v-if="isActingAs" :user="user"/>
        <div class="navbar max-w-6xl mx-auto px-4 gap-1 flex-wrap">
          <a :href="$url('/')" class="mr-2 shrink-0" aria-label="UFOLEP 13 Volley-ball, accueil">
            <img alt="UFOLEP 13 Volley-ball" src="../images/logo-2026.png" class="h-16 w-auto">
          </a>
          <button type="button" class="btn btn-ghost ml-auto xl:hidden" data-testid="nav-toggle"
                  :aria-expanded="menuOpen ? 'true' : 'false'" aria-controls="nav-links"
                  @click="menuOpen = !menuOpen">
            <i class="fas mr-2" :class="menuOpen ? 'fa-xmark' : 'fa-bars'"/>Menu
          </button>
          <div id="nav-links" :class="menuOpen ? 'flex' : 'hidden'"
               class="w-full flex-col items-stretch gap-1 pb-2 max-xl:[&_.btn]:justify-start [&_.btn]:shrink-0
                      xl:flex xl:flex-row xl:items-center xl:w-auto xl:flex-1 xl:pb-0">
            <a :href="$url('/')" class="btn btn-ghost">
              <span><i class="mr-2 fas fa-home"/>Accueil</span>
            </a>

            <div class="dropdown" data-testid="nav-championnats">
              <div tabindex="0" role="button" class="btn btn-ghost">
                <span><i class="fas fa-calendar mr-2"/>Championnats<i class="ml-1 fas fa-chevron-down text-xs"/></span>
              </div>
              <div tabindex="0" class="dropdown-content bg-base-100 rounded-box z-50 mt-3 p-3 shadow-lg border border-base-content/10 w-[min(92vw,32rem)] max-xl:static max-xl:w-full max-xl:mt-1 max-xl:shadow-none">
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-3">
                <div v-for="group in groupedDivisions" :key="group.code_competition">
                  <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 px-2 mb-1">{{ group.libelle }}</p>
                  <ul class="menu menu-sm p-0 w-full">
                    <li v-for="division in group.divisions" :key="division.code_competition + division.division">
                      <router-link :to="'/divisions/' + division.code_competition + '/' + division.division">
                        Division {{ division.division }}
                      </router-link>
                    </li>
                  </ul>
                </div>
                </div>
              </div>
            </div>

            <div class="dropdown" data-testid="nav-coupes">
              <div tabindex="0" role="button" class="btn btn-ghost">
                <span><i class="fas fa-trophy mr-2"/>Coupes<i class="ml-1 fas fa-chevron-down text-xs"/></span>
              </div>
              <div tabindex="0" class="dropdown-content bg-base-100 rounded-box z-50 mt-3 p-3 shadow-lg border border-base-content/10 w-[min(92vw,30rem)] max-xl:static max-xl:w-full max-xl:mt-1 max-xl:shadow-none">
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-2">
                <div v-for="group in groupedPools" :key="group.code_competition" :data-cup="group.code_competition">
                  <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 px-2 mb-1">{{ group.libelle }}</p>
                  <ul class="menu menu-sm p-0 w-full">
                    <li><router-link :to="group.draw"><i class="fas fa-random w-4"/>Tirage</router-link></li>
                    <li><router-link :to="'/rank_for_cup/' + group.code_competition"><i class="fas fa-list-ol w-4"/>Qualifiés</router-link></li>
                    <li><router-link :to="'/finals/' + group.code_competition_finals"><i class="fas fa-trophy w-4"/>Phases finales</router-link></li>
                  </ul>
                  <p v-if="group.divisions.length" class="text-xs text-base-content/60 px-2 mt-2 mb-1">Poules</p>
                  <div v-if="group.divisions.length" class="flex flex-wrap gap-1 px-2" data-testid="nav-cup-pools">
                    <router-link v-for="division in group.divisions" :key="division.code_competition + division.division"
                                 :to="'/divisions/' + division.code_competition + '/' + division.division"
                                 class="btn btn-xs btn-outline">{{ division.division }}</router-link>
                  </div>
                </div>
                </div>
              </div>
            </div>

            <div class="dropdown" data-testid="nav-matchs">
              <div tabindex="0" role="button" class="btn btn-ghost">
                <span><i class="fas fa-volleyball mr-2"/>Matchs<i class="ml-1 fas fa-chevron-down text-xs"/></span>
              </div>
              <ul tabindex="0" class="dropdown-content menu bg-base-100 rounded-box z-50 mt-3 w-60 p-2 shadow-lg border border-base-content/10 max-xl:static max-xl:w-full max-xl:mt-1 max-xl:shadow-none">
                <li><router-link to="/week-matchs"><i class="fas fa-calendar-week w-4"/>Matchs de la semaine</router-link></li>
                <li><router-link to="/last-results"><i class="fas fa-flag-checkered w-4"/>Derniers résultats</router-link></li>
                <li><router-link to="/hall-of-fame"><i class="fas fa-medal w-4"/>Palmarès</router-link></li>
                <li><router-link to="/archives"><i class="fas fa-box-archive w-4"/>Archives des classements</router-link></li>
              </ul>
            </div>

            <div class="dropdown xl:dropdown-end" data-testid="nav-infos">
              <div tabindex="0" role="button" class="btn btn-ghost">
                <span><i class="fas fa-info-circle mr-2"/>Infos<i class="ml-1 fas fa-chevron-down text-xs"/></span>
              </div>
              <div tabindex="0" class="dropdown-content bg-base-100 rounded-box z-50 mt-3 p-3 shadow-lg border border-base-content/10 w-[min(92vw,42rem)] max-xl:static max-xl:w-full max-xl:mt-1 max-xl:shadow-none">
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-3">
                <div>
                  <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 px-2 mb-1">Pratique</p>
                  <ul class="menu menu-sm p-0 w-full">
                    <li><router-link to="/gymnasiums"><i class="fas fa-map w-4"/>Gymnases</router-link></li>
                    <li><router-link to="/teams"><i class="fas fa-address-book w-4"/>Annuaire</router-link></li>
                    <li><router-link to="/web-sites"><i class="fas fa-globe w-4"/>Sites web des clubs</router-link></li>
                    <li><router-link to="/information"><i class="fas fa-circle-info w-4"/>Infos utiles</router-link></li>
                  </ul>
                </div>
                <div>
                  <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 px-2 mb-1">Commission</p>
                  <ul class="menu menu-sm p-0 w-full">
                    <li><router-link to="/commission"><i class="fas fa-users w-4"/>La commission</router-link></li>
                    <li><router-link to="/contact" data-testid="nav-contact"><i class="fas fa-envelope w-4"/>Contacter la commission</router-link></li>
                    <li><router-link to="/accident"><i class="fas fa-kit-medical w-4"/>Déclaration de sinistre</router-link></li>
                    <li><a href="https://cd.ufolep.org/bouchesdurhone/" target="_blank" rel="noopener"><i class="fas fa-link w-4"/>Site de l'UFOLEP 13</a></li>
                  </ul>
                </div>
                <div>
                  <p class="text-xs font-semibold uppercase tracking-wide text-base-content/60 px-2 mb-1">Règlements</p>
                  <ul class="menu menu-sm p-0 w-full">
                    <li><router-link to="/ufolep-rules"><i class="fas fa-book w-4"/>UFOLEP 13</router-link></li>
                    <li><a href="https://www.fivb.com/wp-content/uploads/2025/06/FIVB-Volleyball_Rules2025_2028-FR-v04.pdf"
                           target="_blank" rel="noopener"><i class="fas fa-link w-4"/>FIVB</a></li>
                    <li><a href="https://docs.google.com/document/d/1jhAsF6npsuR7Qgf9v0Yw_30NT26Mz4sjTlSrYvyDnGQ/edit?usp=sharing"
                           target="_blank" rel="noopener"><i class="fas fa-book-open w-4"/>Tuto responsable d'équipe</a></li>
                  </ul>
                </div>
                </div>
              </div>
            </div>

            <!-- profil : en tête du menu replié sur petit écran -->
            <div class="flex items-center gap-1 max-xl:order-first max-xl:border-b max-xl:border-base-content/10 max-xl:pb-2 xl:ml-auto">
              <template v-if="isConnected">
                <a v-if="hasTeam" :href="$url('/pages/my_page.html') + '#/messages'" class="btn btn-ghost btn-circle relative"
                   :aria-label="unreadCount > 0 ? unreadCount + ' message(s) non lu(s)' : 'Messages'" data-testid="navbar-messages">
                  <i class="fas fa-bell"/>
                  <span v-if="unreadCount > 0" class="badge badge-info badge-xs absolute top-1 right-1">{{ unreadCount }}</span>
                </a>
                <account-menu :user="user" :unread-count="unreadCount"/>
              </template>
              <router-link v-else to="/login" class="btn btn-primary" data-testid="navbar-login">
                <span><i class="fas fa-right-to-bracket mr-2"/>Connexion</span>
              </router-link>
            </div>
          </div>
        </div>
      </div>`,
    data() {
        return {
            divisions: [],
            user: null,
            menuOpen: false,
            unreadCount: 0,
        };
    },
    computed: {
        groupedDivisions() {
            return this.group(['m', 'f', 'mo']);
        },
        /**
         * Les deux coupes, toujours listées : tirage, qualifiés et phases
         * finales existent avant que les poules ne soient créées.
         */
        groupedPools() {
            const pools = this.group(['kh', 'c']);
            return CUPS.map((cup) => {
                const found = pools.find((g) => g.code_competition === cup.code_competition);
                return {...cup, libelle: found?.libelle || cup.libelle, divisions: found?.divisions || []};
            });
        },
        isConnected() {
            return this.user !== null;
        },
        isActingAs() {
            return this.user !== null && this.user.is_acting_as === true;
        },
        hasTeam() {
            return this.user !== null && (this.user.is_team_leader === true || this.isActingAs);
        },
    },
    methods: {
        /** Divisions des compétitions demandées, groupées dans leur ordre d'arrivée. */
        group(codes) {
            const groups = [];
            for (const division of this.divisions) {
                if (!codes.includes(division.code_competition)) {
                    continue;
                }
                let group = groups.find((g) => g.code_competition === division.code_competition);
                if (!group) {
                    group = {
                        libelle: division.libelle_competition,
                        code_competition: division.code_competition,
                        divisions: [],
                    };
                    groups.push(group);
                }
                group.divisions.push(division);
            }
            return groups;
        },
        fetch() {
            axios
                .get(`/rest/action.php/rank/getDivisions`)
                .then((response) => {
                    this.divisions = response.data;
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement :", error);
                });
        },
        fetchUserDetails() {
            axios
                .get("/session_user.php")
                .then((response) => {
                    this.user = response.data.error ? null : response.data;
                    if (this.hasTeam && this.user.id_equipe) {
                        axios.get(`/rest/action.php/emails/get_team_emails?id_equipe=${this.user.id_equipe}`)
                            .then((r) => {
                                this.unreadCount = (Array.isArray(r.data) ? r.data : [])
                                    .filter((e) => !parseInt(e.is_read)).length;
                            })
                            .catch(() => {});
                    }
                })
                .catch((error) => {
                    console.log(error)
                });
        },
    },
    watch: {
        $route() {
            document.activeElement?.blur();
            this.menuOpen = false;
        }
    },
    created() {
        this.fetchUserDetails();
        this.fetch();
    },
};
