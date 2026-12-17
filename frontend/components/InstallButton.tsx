'use client';

import { useEffect, useState } from 'react';

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

// Bouton « Installer CareHub » : visible uniquement quand le navigateur
// propose l'installation PWA (Chrome/Edge Android et ordinateurs).
// Sur iPhone/iPad (pas d'événement beforeinstallprompt), un texte guide
// vers « Partager → Sur l'écran d'accueil » quand la PWA n'est pas déjà ouverte.
export default function InstallButton() {
  const [deferred, setDeferred] = useState<BeforeInstallPromptEvent | null>(null);
  const [installed, setInstalled] = useState(false);
  const [iosHint, setIosHint] = useState(false);

  useEffect(() => {
    const standalone =
      window.matchMedia('(display-mode: standalone)').matches ||
      (window.navigator as unknown as { standalone?: boolean }).standalone === true;
    if (standalone) {
      setInstalled(true);
      return;
    }

    const onPrompt = (e: Event) => {
      e.preventDefault();
      setDeferred(e as BeforeInstallPromptEvent);
    };
    const onInstalled = () => {
      setInstalled(true);
      setDeferred(null);
    };

    window.addEventListener('beforeinstallprompt', onPrompt);
    window.addEventListener('appinstalled', onInstalled);

    const ua = window.navigator.userAgent;
    const isIos = /iphone|ipad|ipod/i.test(ua) && !window.matchMedia('(display-mode: standalone)').matches;
    if (isIos) setIosHint(true);

    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt);
      window.removeEventListener('appinstalled', onInstalled);
    };
  }, []);

  if (installed) return null;

  async function install() {
    if (!deferred) return;
    await deferred.prompt();
    const choice = await deferred.userChoice;
    if (choice.outcome === 'accepted') setInstalled(true);
    setDeferred(null);
  }

  return (
    <div className="install-wrap">
      {deferred && (
        <button
          type="button"
          className="btn btn-primary-inline install-btn"
          onClick={install}
        >
          Installer CareHub
        </button>
      )}
      {iosHint && !deferred && (
        <p className="install-ios-hint">
          Sur iPhone/iPad : touchez <strong>Partager</strong> puis{' '}
          <strong>« Sur l'écran d'accueil »</strong> pour installer CareHub.
        </p>
      )}
    </div>
  );
}
