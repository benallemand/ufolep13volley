import { defineAsyncComponent } from 'vue';
import { createRouter, createWebHashHistory } from 'vue-router';

const routes = [
    // Routes pour my_page
    {
        path: '/home',
        component: () => import('../panel/Home.js')
    },
    {
        path: '/login',
        component: () => import('../form/Login.js')
    },
    {
        path: '/reset_password',
        component: () => import('../form/ResetPassword.js')
    },
    {
        // Atterrissage du lien envoyé par email (?id=…&hash=…)
        path: '/reset_password/confirm',
        component: () => import('../panel/ResetPasswordConfirm.js')
    },
    {
        path: '/divisions/:code_competition/:division',
        component: () => import('../panel/Division.js')
    },
    {
        path: '/finals/:code_competition',
        component: () => import('../panel/Finals.js'),
    },
    {
        path: '/rank_for_cup/:code_competition',
        component: () => import('../panel/RankForCup.js'),
    },
    {
        path: '/last-results',
        component: () => import('../panel/LastResults.js'),
    },
    {
        path: '/week-matchs',
        component: () => import('../panel/WeekMatchs.js'),
    },
    {
        path: '/hall-of-fame',
        component: () => import('../panel/HallOfFame.js'),
    },
    {
        path: '/archives',
        component: () => import('../panel/Archives.js'),
    },
    {
        path: '/web-sites',
        component: () => import('../table/WebSites.js'),
    },
    {
        path: '/gymnasiums',
        component: () => import('../table/Gymnasiums.js'),
    },
    {
        path: '/information',
        component: () => import('../panel/Info.js'),
    },
    {
        path: '/commission',
        component: () => import('../table/Commission.js'),
    },
    {
        // formulaire de contact (issue #526), à la place des liens mailto:
        path: '/contact',
        component: () => import('../form/Contact.js'),
    },
    {
        path: '/teams',
        component: () => import('../table/Teams.js'),
    },
    {
        path: '/teams/:id',
        component: () => import('../detail/TeamDetail.js'),
    },
    {
        path: '/accident',
        component: () => import('../panel/Accident.js'),
    },
    {
        path: '/general-rules',
        component: () => import('../panel/RulesDocument.js'),
    },
    {
        path: '/ufolep-rules',
        component: () => import('../panel/UfolepRules.js'),
    },
    {
        path: '/cup-draw/:code_competition',
        component: () => import('../panel/CupDraw.js'),
    },
    {
        path: '/cup-draw-kh',
        component: () => import('../panel/CupDrawKH.js'),
    },
    {
        path: '/cup-draw-admin',
        component: () => import('../panel/CupDrawAdmin.js'),
    },
    {
        path: '/finals-draw-admin/:code_competition',
        component: () => import('../panel/FinalsDrawAdmin.js'),
    },

    {path: '/:pathMatch(.*)*', redirect: '/home'}

];

const router = createRouter({
    history: createWebHashHistory(),
    routes
});

export default {
    components: {
        'main-navbar': defineAsyncComponent(() => import('../navbar/Main.js')),
        'main-footer': defineAsyncComponent(() => import('../footer/Main.js')),
    },
    router,
    template: `
      <div class="min-h-screen flex flex-col bg-base-200">
        <main-navbar></main-navbar>
        <main class="flex-1 p-2">
          <router-view></router-view>
        </main>
        <main-footer/>
      </div>
    `
};
