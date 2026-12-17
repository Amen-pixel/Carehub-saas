'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import InstallButton from '@/components/InstallButton';

const DEMO = { email: 'admin@carehub.demo', password: 'Demo1234!' };

export default function LoginPage() {
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  async function submit(credentials = { email, password }) {
    setError('');
    setLoading(true);
    try {
      await api.login(credentials.email, credentials.password);
      router.push('/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Connexion impossible. Vérifiez que le backend est démarré.');
    } finally {
      setLoading(false);
    }
  }

  return (
    <main className="auth-page">
      <div className="auth-card">
        <Link href="/" className="back-home">
          ← Retour à l’accueil
        </Link>
        <img src="/logo-icon.png" alt="Logo CareHub" className="auth-logo" />
        <h1>Care<span className="logo-accent">Hub</span></h1>
        <p className="auth-subtitle">Connectez-vous à l’espace de votre clinique.</p>

        <form
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          <label htmlFor="email">Email professionnel</label>
          <input
            id="email"
            type="email"
            autoComplete="username"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
          />
          <label htmlFor="password">Mot de passe</label>
          <input
            id="password"
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
          {error && (
            <p className="form-error" role="alert">
              {error}
            </p>
          )}
          <button type="submit" className="btn btn-primary" disabled={loading}>
            {loading ? 'Connexion…' : 'Se connecter'}
          </button>
        </form>

        <div className="demo-box">
          <strong>Démo en un clic :</strong> connectez-vous directement avec le compte administrateur
          de la clinique de démonstration.
        </div>
        <button
          type="button"
          className="btn btn-demo"
          disabled={loading}
          onClick={() => void submit(DEMO)}
        >
          Entrer dans la démo (admin@carehub.demo)
        </button>

        <p className="auth-switch">
          Pas encore de compte ? <Link href="/register">Créer ma clinique</Link>
        </p>

        <InstallButton />
      </div>
    </main>
  );
}
