// Formulaire de contact (issue #526).
//
// Remplace les liens mailto:contact@ : écrit depuis La Poste, Yahoo, Outlook…,
// un message direct pouvait finir en spam. Ici c'est le site qui l'envoie à
// la commission, depuis sa propre adresse, avec celle du visiteur en
// « Répondre à ».
//
// Anti-robots (vérifiés côté serveur, Emails::send_contact_message) : le champ
// `website`, invisible, doit rester vide, et le formulaire ne part pas moins
// de quelques secondes après l'ouverture de la page.
export default {
    template: `
      <div class="p-4 max-w-xl mx-auto" data-testid="contact-page">
        <h1 class="text-2xl font-semibold text-primary mb-2">Contacter la commission</h1>
        <p class="text-sm text-base-content/70 mb-4">
          Votre message est transmis à la commission volley de l'UFOLEP 13, qui vous répondra à l'adresse indiquée.
        </p>

        <div v-if="sent" class="alert alert-success mb-4" data-testid="contact-success">
          <i class="fas fa-envelope-circle-check"></i>
          <span>Message envoyé, merci ! La commission vous répondra à {{ form.email }}.</span>
        </div>
        <div v-if="errorMessage" class="alert alert-error mb-4" data-testid="contact-error">
          <i class="fas fa-triangle-exclamation"></i>
          <span>{{ errorMessage }}</span>
        </div>

        <form v-if="!sent" @submit.prevent="submitForm" class="space-y-3">
          <label class="form-control w-full">
            <span class="label-text font-semibold">Votre nom</span>
            <input v-model.trim="form.name" name="name" type="text" class="input w-full" maxlength="100"
                   required autocomplete="name"/>
          </label>
          <label class="form-control w-full">
            <span class="label-text font-semibold">Votre email</span>
            <input v-model.trim="form.email" name="email" type="email" class="input w-full" maxlength="254"
                   required autocomplete="email" placeholder="mon.adresse@exemple.fr"/>
            <span class="text-xs text-base-content/60">La commission vous répondra à cette adresse.</span>
          </label>
          <label class="form-control w-full">
            <span class="label-text font-semibold">Objet</span>
            <input v-model.trim="form.subject" name="subject" type="text" class="input w-full" maxlength="150" required/>
          </label>
          <label class="form-control w-full">
            <span class="label-text font-semibold">Message</span>
            <textarea v-model="form.message" name="message" class="textarea w-full h-48" minlength="10"
                      maxlength="5000" required></textarea>
            <span class="text-xs text-base-content/60 text-right">{{ form.message.length }} / 5000</span>
          </label>
          <!-- champ piège : invisible pour les humains, rempli par les robots -->
          <div aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden">
            <label>Ne pas remplir <input v-model="form.website" name="website" type="text" tabindex="-1"
                                         autocomplete="off"/></label>
          </div>
          <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="isLoading" data-testid="contact-submit">
              <span v-if="isLoading" class="loading loading-spinner loading-xs"></span>
              <i v-else class="fas fa-paper-plane"></i>
              Envoyer
            </button>
          </div>
        </form>

        <router-link v-if="sent" to="/home" class="btn btn-primary btn-sm">
          <i class="fas fa-home"></i> Retour à l'accueil
        </router-link>
      </div>
    `,
    data() {
        return {
            form: {name: '', email: '', subject: '', message: '', website: ''},
            openedAt: Date.now(),
            isLoading: false,
            sent: false,
            errorMessage: null,
        };
    },
    created() {
        // connecté : l'identifiant est souvent l'email du compte
        axios.get('/session_user.php')
            .then(({data}) => {
                if (!data.error && !this.form.email && /@/.test(data.login || '')) {
                    this.form.email = data.login;
                }
            })
            .catch(() => {});
    },
    methods: {
        submitForm() {
            this.isLoading = true;
            this.errorMessage = null;
            const formData = new FormData();
            Object.entries(this.form).forEach(([key, value]) => formData.append(key, value));
            formData.append('duration', String(Math.floor((Date.now() - this.openedAt) / 1000)));
            axios.post('/rest/action.php/emails/send_contact_message', formData)
                .then(() => {
                    this.sent = true;
                })
                .catch((error) => {
                    this.errorMessage = error.response?.data?.message
                        || "Le message n'a pas pu être envoyé, merci de réessayer plus tard.";
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },
    },
};
