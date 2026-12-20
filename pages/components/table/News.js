/**
 * Dernières nouvelles — liste mobile-first repliable (#230).
 *
 * Affiche uniquement le titre (+ date) de chaque nouvelle ; un tap sur le titre
 * déplie le détail (texte + lien éventuel). Remplace l'ancien tableau large peu
 * lisible sur smartphone. Endpoint inchangé : news/getLastNews.
 */
export default {
    props: {
        /** Nombre de nouvelles affichées d'emblée (0 : toutes). */
        limit: {type: Number, default: 0},
    },
    template: `
      <section class="w-full">
        <h2 class="text-xl font-semibold text-primary mb-3">Dernières nouvelles</h2>
        <div v-if="loading" class="flex flex-col gap-2" aria-busy="true" aria-label="Chargement des nouvelles"
             data-testid="news-loading">
          <div v-for="n in (limit || 3)" :key="n" class="card bg-base-100 border border-base-300 px-4 py-3 gap-2">
            <div class="skeleton h-4" :class="n % 2 ? 'w-3/4' : 'w-11/12'"></div>
            <div class="skeleton h-3 w-24"></div>
          </div>
        </div>
        <div v-else-if="failed" role="alert" class="alert alert-soft text-sm" data-testid="news-failed">
          <i class="fas fa-circle-exclamation"></i>
          <span>Impossible de charger les nouvelles.</span>
          <button type="button" class="btn btn-sm btn-ghost text-primary" @click="fetch">Réessayer</button>
        </div>
        <div v-else class="flex flex-col gap-2">
          <div v-for="item in visibleItems" :key="item.id"
               class="card bg-base-100 border border-base-300">
            <button type="button"
                    class="flex items-center justify-between gap-2 w-full text-left px-4 py-3 min-h-[44px]"
                    :aria-expanded="isOpen(item.id)"
                    @click="toggle(item.id)">
              <span class="flex flex-col">
                <span class="font-semibold">{{ item.title }}</span>
                <span class="text-xs font-mono tabular-nums text-base-content/60">{{ item.news_date }}</span>
              </span>
              <i class="fas fa-chevron-down transition-transform shrink-0"
                 :class="{ 'rotate-180': isOpen(item.id) }"></i>
            </button>
            <div v-if="isOpen(item.id)" class="px-4 pb-4 border-t border-base-200 pt-3">
              <div class="prose max-w-none text-sm" v-html="item.text"></div>
              <a v-if="item.file_path && item.file_path.length > 0"
                 class="link link-primary inline-block mt-2 text-sm"
                 :href="$url(item.file_path)" target="_blank" rel="noopener">
                <i class="fas fa-up-right-from-square mr-1"></i>Lire le document
              </a>
            </div>
          </div>
          <button v-if="hiddenCount > 0" type="button" class="btn btn-ghost btn-sm self-start text-primary"
                  data-testid="news-more" @click="showAll = true">
            Voir les {{ hiddenCount }} autres<i class="fas fa-chevron-down text-xs ml-1"></i>
          </button>
          <p v-if="items.length === 0" class="text-center opacity-60 text-sm py-4">
            Aucune nouvelle pour le moment.
          </p>
        </div>
      </section>
    `,
    data() {
        return {
            items: [],
            openIds: [],
            showAll: false,
            loading: true,
            failed: false,
            fetchUrl: "/rest/action.php/news/getLastNews"
        };
    },
    computed: {
        visibleItems() {
            return this.limit && !this.showAll ? this.items.slice(0, this.limit) : this.items;
        },
        hiddenCount() {
            return this.items.length - this.visibleItems.length;
        },
    },
    methods: {
        isOpen(id) {
            return this.openIds.includes(id);
        },
        toggle(id) {
            if (this.openIds.includes(id)) {
                this.openIds = this.openIds.filter((openId) => openId !== id);
            } else {
                this.openIds.push(id);
            }
        },
        fetch() {
            this.loading = true;
            this.failed = false;
            axios
                .get(this.fetchUrl)
                .then((response) => {
                    this.items = Array.isArray(response.data) ? response.data : [];
                })
                .catch((error) => {
                    console.error("Erreur lors du chargement:", error);
                    this.failed = true;
                })
                .finally(() => {
                    this.loading = false;
                });
        },
    },
    created() {
        this.fetch();
    },
};
