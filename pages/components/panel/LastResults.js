import { defineAsyncComponent } from 'vue';

export default {
    components: {
        'matchs-table': defineAsyncComponent(() => import('../table/Matchs.js')),
    },
    template: `
        <div>
          <h1 class="text-2xl font-semibold text-primary mb-4">Derniers résultats</h1>
          <matchs-table :key="last-results" :fetch-url="matchesFetchUrl"></matchs-table>
        </div>
    `,
    computed: {
        matchesFetchUrl() {
            return `/rest/action.php/matchmgr/getLastResults`;
        }
    }
};
