import {url} from '../../../utils/basePath.js';

export default {
    template: `
      <div class="bg-base-100 border-b border-base-content/10">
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
                      xl:flex xl:flex-row xl:flex-wrap xl:items-center xl:w-auto xl:flex-1 xl:pb-0">
          <a :href="$url('/')" class="btn btn-ghost">
            <span><i class="mr-2 fas fa-home"/>Accueil</span>
          </a>
          <div class="dropdown">
            <div tabindex="0" role="button" class="btn btn-ghost">
              <span><i class="fas fa-calendar mr-2"/>Championnats<i class="ml-1 fas fa-chevron-down"/></span>
            </div>
            <ul tabindex="0" class="dropdown-content menu bg-base-100 rounded-box z-50 mt-3 w-52 p-2 shadow-sm">
              <template v-for="group in groupedDivisions">
                <li class="menu-title">{{ group.libelle }}</li>
                <li v-for="division in group.divisions" :key="division.code_competition+division.division">
                  <router-link :to="'/divisions/'+division.code_competition+'/'+ division.division">
                    Division {{ division.division }}
                  </router-link>
                </li>
              </template>
            </ul>
          </div>
          <div class="dropdown">
            <div tabindex="0" role="button" class="btn btn-ghost">
              <span><i class="fas fa-trophy mr-2"/>Coupes<i class="ml-1 fas fa-chevron-down"/></span>
            </div>
            <ul tabindex="0" class="dropdown-content menu bg-base-100 rounded-box z-50 mt-3 w-56 p-2 shadow-sm">
              <li>
                <details>
                  <summary><i class="fas fa-random mr-2"/>Tirages</summary>
                  <ul>
                    <li>
                      <router-link to="/cup-draw/m">Coupe Isoardi</router-link>
                    </li>
                    <li>
                      <router-link to="/cup-draw-kh">Coupe Khoury Hanna</router-link>
                    </li>
                  </ul>
                </details>
              </li>
              <li>
                <details>
                  <summary><i class="fas fa-th mr-2"/>Poules</summary>
                  <ul>
                    <template v-for="group in groupedPools">
                      <li class="menu-title">{{ group.libelle }}</li>
                      <li>
                        <div class="flex flex-wrap gap-1 p-1">
                          <router-link
                            v-for="division in group.divisions"
                            :key="division.code_competition+division.division"
                            :to="'/divisions/'+division.code_competition+'/'+division.division"
                            class="btn btn-xs btn-outline">
                            {{ division.division }}
                          </router-link>
                        </div>
                      </li>
                    </template>
                  </ul>
                </details>
              </li>
              <li>
                <details>
                  <summary><i class="fas fa-list-ol mr-2"/>Qualifiés</summary>
                  <ul>
                    <template v-for="group in groupedPools">
                      <li>
                        <router-link :to="'/rank_for_cup/'+group.code_competition">
                          {{ group.libelle }}
                        </router-link>
                      </li>
                    </template>
                  </ul>
                </details>
              </li>
              <li>
                <details>
                  <summary><i class="fas fa-trophy mr-2"/>Phases finales</summary>
                  <ul>
                    <template v-for="group in groupedPools">
                      <li>
                        <router-link :to="'/finals/'+group.code_competition_finals">
                          {{ group.libelle }}
                        </router-link>
                      </li>
                    </template>
                  </ul>
                </details>
              </li>
            </ul>
          </div>
          <div class="dropdown">
            <div tabindex="0" role="button" class="btn btn-ghost">
              <span><i class="fas fa-info-circle mr-2"/>Informations<i class="ml-1 fas fa-chevron-down"/></span>
            </div>
            <ul tabindex="0" class="dropdown-content menu bg-base-100 rounded-box z-50 mt-3 w-64 p-2 shadow-sm">
              <li>
                <router-link :to="'/week-matchs'">
                  <i class="fas fa-calendar-week mr-2"/>Matchs de la semaine
                </router-link>
              </li>
              <li>
                <router-link :to="'/last-results'">
                  <i class="fas fa-flag-checkered mr-2"/>Derniers résultats
                </router-link>
              </li>
              <li>
                <router-link :to="'/hall-of-fame'">
                  <i class="fas fa-medal mr-2"/>Palmarès
                </router-link>
              </li>
              <li>
                <router-link :to="'/archives'">
                  <i class="fas fa-box-archive mr-2"/>Archives des classements
                </router-link>
              </li>
              <li>
                <router-link :to="'/teams'">
                  <i class="fas fa-address-book mr-2"/>Annuaire
                </router-link>
              </li>
              <li>
                <router-link :to="'/gymnasiums'">
                  <i class="fas fa-map mr-2"/>Gymnases
                </router-link>
              </li>
              <li>
                <a href="https://docs.google.com/document/d/1jhAsF6npsuR7Qgf9v0Yw_30NT26Mz4sjTlSrYvyDnGQ/edit?usp=sharing"
                   target="_blank"><i class="fas fa-book-open mr-2"/>Tuto responsable
                  d'équipe</a></li>
              <li>
                <router-link :to="'/information'">
                  <i class="fas fa-circle-info mr-2"/>Infos utiles
                </router-link>
              </li>
              <li>
                <router-link :to="'/commission'">
                  <i class="fas fa-users mr-2"/>Commission
                </router-link>
              </li>
              <li>
                <router-link :to="'/contact'" data-testid="nav-contact">
                  <i class="fas fa-envelope mr-2"/>Contacter la commission
                </router-link>
              </li>
              <li>
                <router-link :to="'/accident'">
                  <i class="fas fa-kit-medical mr-2"/>Déclaration de sinistre
                </router-link>
              </li>
              <li>
                <router-link :to="'/web-sites'">
                  <i class="fas fa-globe mr-2"/>Sites web des clubs
                </router-link>
              </li>
              <li>
                <a href="https://cd.ufolep.org/bouchesdurhone/" target="_blank"><i class="fas fa-link mr-2"/>Site de
                  l'UFOLEP 13</a>
              </li>
              <li class="menu-title">Règlements</li>
              <li>
                <a href="https://www.fivb.com/wp-content/uploads/2025/06/FIVB-Volleyball_Rules2025_2028-FR-v04.pdf"
                   target="_blank">
                  <i class="fas fa-link mr-2"/>FIVB
                </a>
              </li>
              <li>
                <router-link :to="'/ufolep-rules'">
                  <i class="fas fa-book mr-2"/>Ufolep 13
                </router-link>
              </li>
            </ul>
          </div>
          <div class="flex flex-col xl:flex-row xl:flex-wrap xl:items-center gap-1 xl:ml-auto">
          <div v-if="isActingAs" class="flex gap-1 items-center">
            <div class="badge badge-warning gap-2">
              <i class="fas fa-user-secret"/>
              Mode: {{ this.user.login }}
            </div>
            <button class="btn btn-warning btn-sm" @click="switchBackToAdmin">
              <i class="fas fa-arrow-left mr-1"/>Retour Admin
            </button>
          </div>
          <div v-if="isConnected" class="flex flex-col xl:flex-row gap-1">
            <a class="btn btn-ghost"
               v-if="user.is_admin && !isActingAs"
               :href="$url('/admin/')">
              <span><i class="fas fa-gear mr-2"/>Administration</span>
            </a>
            <a class="btn btn-ghost"
               v-if="user.is_team_leader || user.is_club_leader || isActingAs"
               :href="$url('/pages/my_page.html')">
              <span><i class="fas fa-user mr-2"/>{{ this.user.login }}</span>
            </a>
            <a class="btn btn-ghost" :href="$url('/rest/action.php/usermanager/logout')">
              <span><i class="fas fa-right-from-bracket mr-2"/>Déconnexion</span>
            </a>
          </div>
          <div v-if="!isConnected" class="flex gap-1">
            <router-link :to="'/login'" class="btn btn-primary" data-testid="navbar-login">
              <span><i class="fas fa-right-to-bracket mr-2"/>Connexion</span>
            </router-link>
          </div>
          <!-- #542 : réservé aux responsables de club connectés -->
          <a v-if="isConnected && user.is_club_leader" class="btn btn-ghost" data-testid="navbar-register"
             :href="$url('/register.php')">
            <span><i class="fas fa-user-plus mr-2"/>Inscrire une équipe</span>
          </a>
          </div>
          </div>
        </div>
      </div>`,
    data() {
        return {
            divisions: [],
            user: null,
            menuOpen: false,
        };
    },
    computed: {
        groupedDivisions() {
            return this.divisions.filter((division) => {
                return ['m', 'f', 'mo'].includes(division.code_competition);
            }).reduce((acc, division) => {
                if (!acc[division.code_competition]) {
                    acc[division.code_competition] = {
                        libelle: division.libelle_competition,
                        code_competition: division.code_competition,
                        divisions: [],
                    };
                }
                acc[division.code_competition].divisions.push(division);
                return acc;
            }, {});
        },
        groupedPools() {
            return this.divisions.filter((division) => {
                return ['kh', 'c'].includes(division.code_competition);
            }).reduce((acc, division) => {
                if (!acc[division.code_competition]) {
                    acc[division.code_competition] = {
                        libelle: division.libelle_competition,
                        code_competition: division.code_competition,
                        code_competition_finals: division.code_competition === 'c' ? 'cf' : 'kf',
                        divisions: [],
                    };
                }
                acc[division.code_competition].divisions.push(division);
                return acc;
            }, {});
        }, isConnected() {
            return this.user !== null;
        },
        isActingAs() {
            return this.user !== null && this.user.is_acting_as === true;
        },
    },
    methods: {
        fetch() {
            axios
                .get(`/rest/action.php/rank/getDivisions`)
                .then((response) => {
                    this.divisions = response.data;
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement :", error);
                });
        }, fetchUserDetails() {
            axios
                .get("/session_user.php")
                .then((response) => {
                    if (response.data.error) {
                        this.user = null;
                    } else {
                        this.user = response.data;
                    }
                })
                .catch((error) => {
                    console.log(error)
                });
        },
        switchBackToAdmin() {
            axios
                .post("/rest/action.php/usermanager/switch_back_to_admin")
                .then((response) => {
                    if (response.data.success) {
                        window.location.href = url('/admin/');
                    } else {
                        alert('Erreur: ' + response.data.message);
                    }
                })
                .catch((error) => {
                    console.error("Erreur lors du retour admin:", error);
                    alert('Erreur de communication avec le serveur');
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