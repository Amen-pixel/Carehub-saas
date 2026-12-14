'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { api, ApiError } from '@/lib/api';

export default function RegisterPage() {
  const router = useRouter();
  const [form, setForm] = useState({
    organization_name: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
  });
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm((current) => ({ ...current, [key]: e.target.value }));

  async function onSubmit(event: React.FormEvent) {
    event.preventDefault();
    setError('');
    setLoading(true);
    try {
      await api.register(form);
      router.push('/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Inscription impossible.');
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
        <p className="auth-subtitle">Créez l’espace de votre clinique et votre compte administrateur.</p>

        <form onSubmit={onSubmit}>
          <label htmlFor="organization_name">Nom de la clinique / du cabinet</label>
          <input id="organization_name" value={form.organization_name} onChange={set('organization_name')} required placeholder="Ex. Clinique Saint-Luc Cotonou" />
          <label htmlFor="name">Votre nom complet</label>
          <input id="name" value={form.name} onChange={set('name')} required autoComplete="name" />
          <label htmlFor="email">Email professionnel</label>
          <input id="email" type="email" value={form.email} onChange={set('email')} required autoComplete="email" />
          <label htmlFor="password">Mot de passe (8 caractères minimum)</label>
          <input id="password" type="password" value={form.password} onChange={set('password')} required minLength={8} autoComplete="new-password" />
          <label htmlFor="password_confirmation">Confirmer le mot de passe</label>
          <input id="password_confirmation" type="password" value={form.password_confirmation} onChange={set('password_confirmation')} required autoComplete="new-password" />
          {error && (
            <p className="form-error" role="alert">
              {error}
            </p>
          )}
          <button type="submit" className="btn btn-primary" disabled={loading}>
            {loading ? 'Création…' : 'Créer mon espace clinique'}
          </button>
        </form>

        <p className="auth-switch">
          Déjà inscrit ? <Link href="/login">Se connecter</Link>
        </p>
      </div>
    </main>
  );
}
