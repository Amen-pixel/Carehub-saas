import './landing.css';
import ThemeToggle from '@/components/ThemeToggle';
import InstallButton from '@/components/InstallButton';

/* Icônes SVG inline (style « traits », cohérent avec un produit SaaS) */
function Icon({ children }: { children: React.ReactNode }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {children}
    </svg>
  );
}

const UsersIcon = () => (
  <Icon>
    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
    <circle cx="9" cy="7" r="4" />
    <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
    <path d="M16 3.13a4 4 0 0 1 0 7.75" />
  </Icon>
);

const CalendarIcon = () => (
  <Icon>
    <rect x="3" y="4" width="18" height="18" rx="2" />
    <path d="M16 2v4M8 2v4M3 10h18" />
  </Icon>
);

const ReceiptIcon = () => (
  <Icon>
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
    <path d="M14 2v6h6M16 13H8M16 17H8M10 9H8" />
  </Icon>
);

const PhoneIcon = () => (
  <Icon>
    <rect x="7" y="2" width="10" height="20" rx="2" />
    <path d="M12 18h.01" />
  </Icon>
);

const ShieldIcon = () => (
  <Icon>
    <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
  </Icon>
);

const ChartIcon = () => (
  <Icon>
    <path d="M3 3v18h18" />
    <path d="M7 15v3M12 10v8M17 5v13" />
  </Icon>
);

const FEATURES = [
  {
    Icon: UsersIcon,
    title: 'Dossiers patients',
    text: 'Créez et retrouvez les dossiers de vos patients en quelques secondes : coordonnées, naissance, notes. Recherche instantanée par nom ou téléphone à l’accueil.',
  },
  {
    Icon: CalendarIcon,
    title: 'Agenda sans conflits',
    text: 'Planifiez les consultations par praticien avec une protection anti-chevauchement : impossible de réserver deux rendez-vous au même créneau pour le praticien ou le patient.',
  },
  {
    Icon: ReceiptIcon,
    title: 'Facturation en FCFA',
    text: 'Émettez des factures numérotées par votre clinique, avec lignes libres, échéances et suivi du reste à payer. Aucun paiement ne peut dépasser le dû.',
  },
  {
    Icon: PhoneIcon,
    title: 'Paiements Mobile Money',
    text: 'Encaissez via MTN MoMo et Moov Money avec FedaPay ou KKiaPay. Les webhooks signés valident automatiquement chaque paiement — jamais sur simple déclaration du client.',
  },
  {
    Icon: ChartIcon,
    title: 'Pilotage en temps réel',
    text: 'Patients du jour, rendez-vous à venir, reste à recouvrer : le tableau de bord de la direction affiche l’activité de la clinique en un coup d’œil.',
  },
  {
    Icon: ShieldIcon,
    title: 'Données isolées & sécurisées',
    text: 'Chaque clinique dispose d’un espace strictement isolé (multi-tenant). Rôles différenciés, sessions JWT en cookies HttpOnly avec rotation des refresh tokens.',
  },
];

const DEMO_ACCOUNTS = [
  { role: 'Administrateur', email: 'admin@carehub.demo' },
  { role: 'Manager', email: 'manager@carehub.demo' },
  { role: 'Secrétaire', email: 'secretary@carehub.demo' },
  { role: 'Praticien', email: 'practitioner@carehub.demo' },
];

const FAQS = [
  {
    q: 'Mes données sont-elles séparées de celles des autres cliniques ?',
    a: 'Oui. CareHub est multi-tenant : chaque organisation (clinique ou cabinet) possède un espace isolé. Toutes les requêtes sont filtrées par organisation côté serveur, et des tests automatisés vérifient qu’aucun compte ne peut accéder aux données d’une autre clinique.',
  },
  {
    q: 'Puis-je encaisser de vrais paiements Mobile Money ?',
    a: 'Oui, via FedaPay ou KKiaPay : il suffit de brancher vos clés marchand (sandbox pour tester, puis production). Le statut d’un paiement n’est validé que par le webhook signé du prestataire — jamais par ce que l’utilisateur déclare dans son navigateur. La démo publique utilise un mode simulé.',
  },
  {
    q: 'Faut-il installer quelque chose ?',
    a: 'Non pour vos équipes : CareHub fonctionne dans le navigateur. Pour les développeurs, tout le projet (frontend, backend, base de données) se lance en une commande avec Docker Compose.',
  },
  {
    q: 'Quels rôles puis-je attribuer à mon équipe ?',
    a: 'Administrateur de la clinique, manager, secrétaire et praticien disposent de permissions distinctes (RBAC) : le praticien consulte son agenda sans pouvoir modifier les dossiers, la secrétaire accueille les patients et encaisse, la direction pilote l’activité et les finances.',
  },
];

export default function LandingPage() {
  return (
    <div className="landing">
      {/* ── Navigation ─────────────────────────────────────────── */}
      <header className="landing-nav">
        <div className="landing-wrap landing-nav-inner">
          <a className="landing-brand" href="#top">
            <img src="/logo-icon.png" alt="" className="landing-logo" />
            Care<span>Hub</span>
          </a>
          <nav className="landing-nav-links" aria-label="Navigation de la page de présentation">
            <a href="#fonctionnalites">Fonctionnalités</a>
            <a href="#apercu">Aperçu</a>
            <a href="#pour-qui">Pour qui</a>
            <a href="#securite">Sécurité</a>
            <a href="#demo">Démo</a>
          </nav>
          <div className="landing-nav-actions">
            <ThemeToggle className="landing-btn landing-btn-outline-dark landing-btn-small" />
            <a className="landing-btn landing-btn-outline-dark landing-btn-small landing-login-link" href="/login">
              Se connecter
            </a>
            <a className="landing-btn landing-btn-primary landing-btn-small" href="/login">
              Essayer la démo
            </a>
          </div>
        </div>
      </header>

      <main id="top">
        {/* ── Hero ─────────────────────────────────────────────── */}
        <section className="hero">
          <div className="landing-wrap hero-grid">
            <div>
              <span className="eyebrow">SaaS pour cliniques & cabinets — Cotonou, Bénin</span>
              <h1>
                La gestion de votre clinique, <span className="accent">simple, sûre</span> et pensée pour le
                Mobile Money.
              </h1>
              <p className="hero-lead">
                Patients, rendez-vous, factures et encaissements MTN/Moov réunis dans un seul espace de travail
                pour votre clinique. Chaque établissement dispose de ses données isolées, son équipe a les bons
                rôles, et chaque franc encaissé est validé par votre prestataire de paiement.
              </p>
              <div className="hero-ctas">
                <InstallButton variant="hero" />
                <a className="landing-btn landing-btn-light" href="/login">
                  Entrer dans la démo en 1 clic
                </a>
                <a className="landing-btn landing-btn-outline" href="/register">
                  Créer ma clinique
                </a>
              </div>
              <ul className="hero-trust">
                <li>Démo publique immédiate, sans installation</li>
                <li>Reçus PDF instantanés après chaque paiement</li>
                <li>Conçu pour les réalités béninoises (FCFA, Mobile Money)</li>
              </ul>
            </div>

            <div className="hero-visual">
              <div className="browser-frame">
                <div className="browser-bar">
                  <span className="browser-dot" style={{ background: '#f87171' }} />
                  <span className="browser-dot" style={{ background: '#fbbf24' }} />
                  <span className="browser-dot" style={{ background: '#34d399' }} />
                  <span className="browser-url">carehub-web.onrender.com/dashboard</span>
                </div>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-light" src="/screenshots/dashboard.png" alt="Tableau de bord CareHub (mode clair) : statistiques de la clinique, modules et équipe" />
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-dark" src="/screenshots/dashboard-dark.png" alt="Tableau de bord CareHub (mode sombre) : statistiques de la clinique, modules et équipe" />
              </div>
              <div className="float-card float-paid">
                <span className="float-dot">● Facture payée</span>
                <strong>25 000 FCFA — reçu PDF émis</strong>
                <span className="float-sub">INV-2026-0001 · Mobile Money</span>
              </div>
              <div className="float-card float-rdv">
                <span className="float-dot">● Rendez-vous confirmé</span>
                <strong>Aujourd’hui à 09:00</strong>
                <span className="float-sub">Consultation générale</span>
              </div>
            </div>
          </div>
        </section>

        {/* ── Publics visés ────────────────────────────────────── */}
        <section className="trust-strip">
          <div className="landing-wrap">
            <p>Conçu pour les établissements de santé privés</p>
            <div className="trust-chips">
              <span>Cabinets médicaux</span>
              <span>Cliniques privées</span>
              <span>Centres de santé</span>
              <span>Cabinets dentaires</span>
              <span>Maternités</span>
              <span>Centres de diagnostic</span>
            </div>
          </div>
        </section>

        {/* ── Fonctionnalités ──────────────────────────────────── */}
        <section className="landing-section" id="fonctionnalites">
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow">Fonctionnalités</p>
              <h2>Tout le quotidien de la clinique, sans la paperasse</h2>
              <p>
                De l’accueil du patient à l’encaissement de la facture, CareHub couvre le parcours complet —
                avec la rigueur d’un logiciel métier, pas d’un tableur.
              </p>
            </div>
            <div className="features-grid">
              {FEATURES.map(({ Icon: FeatureIcon, title, text }) => (
                <article className="feature-card" key={title}>
                  <div className="feature-icon">
                    <FeatureIcon />
                  </div>
                  <h3>{title}</h3>
                  <p>{text}</p>
                </article>
              ))}
            </div>
          </div>
        </section>

        {/* ── Aperçu avec captures réelles ─────────────────────── */}
        <section className="landing-section landing-section-alt" id="apercu">
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow">Aperçu</p>
              <h2>Le produit, en images réelles</h2>
              <p>Captures de la démo publique — données fictives, écrans réels.</p>
            </div>

            <div className="showcase-row">
              <div className="showcase-copy">
                <h3>Encaissez en Mobile Money, sans erreur</h3>
                <p>
                  Émettez une facture en quelques lignes, encaissez par MTN MoMo ou Moov Money, et délivrez le
                  reçu PDF immédiatement. Le paiement n’est marqué « payé » que lorsque le prestataire le
                  confirme par webhook signé.
                </p>
                <ul className="check-list">
                  <li>Paiements partiels ou totaux, reste à payer toujours visible</li>
                  <li>FedaPay et KKiaPay branchables (mode sandbox intégré)</li>
                  <li>Reçus PDF avec tampon « Payée » générés côté serveur</li>
                </ul>
              </div>
              <div className="browser-frame showcase-visual">
                <div className="browser-bar">
                  <span className="browser-dot" style={{ background: '#f87171' }} />
                  <span className="browser-dot" style={{ background: '#fbbf24' }} />
                  <span className="browser-dot" style={{ background: '#34d399' }} />
                  <span className="browser-url">/billing</span>
                </div>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-light" src="/screenshots/billing.png" alt="Écran de facturation CareHub (mode clair) : factures, montants payés et reste à payer, boutons d’encaissement et de reçu PDF" />
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-dark" src="/screenshots/billing-dark.png" alt="Écran de facturation CareHub (mode sombre) : factures, montants payés et reste à payer, boutons d’encaissement et de reçu PDF" />
              </div>
            </div>

            <div className="showcase-row reverse">
              <div className="showcase-copy">
                <h3>Un agenda qui ne se trompe jamais</h3>
                <p>
                  Chaque rendez-vous est lié à un patient et à un praticien. Le système refuse les
                  chevauchements de créneaux et suit le parcours de chaque consultation, du premier passage à
                  la visite terminée.
                </p>
                <ul className="check-list">
                  <li>Protection anti-double-réservation praticien et patient</li>
                  <li>Statuts clairs : prévu, confirmé, terminé, absent, annulé</li>
                  <li>Le praticien ne voit que son agenda</li>
                </ul>
              </div>
              <div className="browser-frame showcase-visual">
                <div className="browser-bar">
                  <span className="browser-dot" style={{ background: '#f87171' }} />
                  <span className="browser-dot" style={{ background: '#fbbf24' }} />
                  <span className="browser-dot" style={{ background: '#34d399' }} />
                  <span className="browser-url">/appointments</span>
                </div>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-light" src="/screenshots/appointments.png" alt="Écran des rendez-vous CareHub (mode clair) : agenda filtré par date et praticien, actions de confirmation et d’annulation" />
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img className="shot-dark" src="/screenshots/appointments-dark.png" alt="Écran des rendez-vous CareHub (mode sombre) : agenda filtré par date et praticien, actions de confirmation et d’annulation" />
              </div>
            </div>
          </div>
        </section>

        {/* ── Pour qui ─────────────────────────────────────────── */}
        <section className="landing-section" id="pour-qui">
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow">Pour chaque rôle</p>
              <h2>Chacun voit ce qu’il doit voir</h2>
              <p>Des permissions fines (RBAC) protègent les données sensibles : on ne peut pas contourner un rôle en modifiant l’interface.</p>
            </div>
            <div className="roles-grid">
              <article className="role-card featured">
                <h3>Direction &amp; Manager</h3>
                <p className="role-for">Piloter l’établissement</p>
                <ul>
                  <li>Patients, rendez-vous du jour et reste à recouvrer en temps réel</li>
                  <li>Supervision de l’équipe et des encaissements</li>
                  <li>Accès complet à la facturation et aux paiements</li>
                </ul>
              </article>
              <article className="role-card">
                <h3>Secrétaire &amp; Accueil</h3>
                <p className="role-for">Le quotidien, sans friction</p>
                <ul>
                  <li>Créer les dossiers patients et planifier les visites</li>
                  <li>Émettre les factures et encaisser en Mobile Money</li>
                  <li>Remettre le reçu PDF au patient en quelques secondes</li>
                </ul>
              </article>
              <article className="role-card">
                <h3>Praticiens</h3>
                <p className="role-for">Se concentrer sur les soins</p>
                <ul>
                  <li>Agenda personnel clair, sans double réservation</li>
                  <li>Consultation des dossiers patients de son établissement</li>
                  <li>Aucun accès aux finances ni aux paramètres</li>
                </ul>
              </article>
            </div>
          </div>
        </section>

        {/* ── Comment ça marche ────────────────────────────────── */}
        <section className="landing-section landing-section-alt" id="comment-ca-marche">
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow">Démarrage</p>
              <h2>Opérationnel en trois étapes</h2>
            </div>
            <div className="steps-grid">
              <div className="step-card">
                <div className="step-number">1</div>
                <h3>Créez votre clinique</h3>
                <p>Inscrivez votre établissement : un espace isolé et un compte administrateur sont créés immédiatement.</p>
              </div>
              <div className="step-card">
                <div className="step-number">2</div>
                <h3>Organisez votre équipe</h3>
                <p>Ajoutez managers, secrétaires et praticiens avec le niveau d’accès adapté à chacun.</p>
              </div>
              <div className="step-card">
                <div className="step-number">3</div>
                <h3>Encaissez en Mobile Money</h3>
                <p>Facturez en FCFA, encaissez par MTN/Moov via FedaPay ou KKiaPay, délivrez les reçus PDF.</p>
              </div>
            </div>
          </div>
        </section>

        {/* ── Sécurité ─────────────────────────────────────────── */}
        <section className="landing-section security" id="securite">
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow" style={{ color: '#5eead4' }}>Sécurité &amp; confiance</p>
              <h2>Construit comme un vrai SaaS d’entreprise</h2>
              <p>Les mêmes réflexes que les produits utilisés en production, dès la première version.</p>
            </div>
            <div className="security-grid">
              <div className="security-item">
                <h3>Isolation des données (multi-tenant)</h3>
                <p>Chaque requête est filtrée par organisation côté serveur. Les tests automatisés vérifient qu’une clinique ne peut jamais lire les données d’une autre.</p>
              </div>
              <div className="security-item">
                <h3>Sessions JWT en cookies HttpOnly</h3>
                <p>Access token de courte durée et refresh token rotatif en cookies inaccessibles au JavaScript — avec détection de réutilisation et révocation immédiate des sessions en cas de vol suspecté.</p>
              </div>
              <div className="security-item">
                <h3>Webhooks de paiement authentifiés</h3>
                <p>Chaque webhook est vérifié par signature HMAC, journalisé et traité une seule fois (idempotent) : les rejeux du prestataire ne peuvent pas re-créditer une facture.</p>
              </div>
              <div className="security-item">
                <h3>Qualité vérifiable</h3>
                <p>Des tests automatisés (authentification, isolation, rendez-vous, paiements) tournent à chaque évolution du code. Le code source est public et auditable.</p>
              </div>
            </div>
          </div>
        </section>

        {/* ── Démo ─────────────────────────────────────────────── */}
        <section className="landing-section" id="demo">
          <div className="landing-wrap">
            <div className="demo-box">
              <h2>Essayez la démo, en un clic</h2>
              <p>
                Explorez une clinique fictive complète : patients, rendez-vous, factures impayées et payées,
                encaissements simulés. Connectez-vous avec le rôle de votre choix — ou créez votre propre
                établissement.
              </p>
              <div className="demo-accounts">
                {DEMO_ACCOUNTS.map((account) => (
                  <div className="demo-account" key={account.email}>
                    <strong>{account.role}</strong>
                    <code>{account.email}</code>
                    <code>Mot de passe : Demo1234!</code>
                  </div>
                ))}
              </div>
              <div className="demo-actions">
                <a className="landing-btn landing-btn-primary" href="/login">
                  Entrer dans la démo
                </a>
                <a className="landing-btn landing-btn-outline-dark" href="/register">
                  Créer ma clinique
                </a>
              </div>
            </div>
          </div>
        </section>

        {/* ── FAQ ──────────────────────────────────────────────── */}
        <section className="landing-section landing-section-alt" style={{ paddingTop: 20 }}>
          <div className="landing-wrap">
            <div className="section-head">
              <p className="section-eyebrow">Questions fréquentes</p>
              <h2>Ce que vous vous demandez peut-être</h2>
            </div>
            <div className="faq-list">
              {FAQS.map((faq) => (
                <details key={faq.q}>
                  <summary>{faq.q}</summary>
                  <p>{faq.a}</p>
                </details>
              ))}
            </div>
          </div>
        </section>

        {/* ── CTA final ────────────────────────────────────────── */}
        <section className="landing-section" style={{ paddingTop: 0 }}>
          <div className="landing-wrap">
            <div className="cta-final">
              <h2>Prêt à moderniser la gestion de votre clinique ?</h2>
              <p>
                Rejoignez les établissements qui gèrent patients, rendez-vous et encaissements Mobile Money
                depuis un seul espace — sécurisé, isolé et pensé pour le marché béninois.
              </p>
              <div className="hero-ctas" style={{ justifyContent: 'center', marginBottom: 0 }}>
                <a className="landing-btn landing-btn-light" href="/register">
                  Créer mon espace clinique
                </a>
                <a className="landing-btn landing-btn-outline" href="/login">
                  Voir la démo
                </a>
              </div>
            </div>
          </div>
        </section>
      </main>

      {/* ── Footer ─────────────────────────────────────────────── */}
      <footer className="landing-footer">
        <div className="landing-wrap footer-inner">
          <a className="landing-brand" href="#top">
            <img src="/logo-icon.png" alt="" className="landing-logo" />
            Care<span>Hub</span>
          </a>
          <nav className="footer-links" aria-label="Pied de page">
            <a href="#fonctionnalites">Fonctionnalités</a>
            <a href="#demo">Démo</a>
            <a href="/login">Se connecter</a>
            <a href="/register">Créer ma clinique</a>
            <a href="https://github.com/Amen-pixel/carehub-saas" target="_blank" rel="noreferrer">
              Code source
            </a>
          </nav>
          <p className="footer-note">
            CareHub — plateforme de démonstration (données fictives). Conçu pour les cliniques et cabinets du Bénin.
          </p>
        </div>
      </footer>
    </div>
  );
}
