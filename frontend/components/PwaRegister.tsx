'use client';

import { useEffect } from 'react';

// Enregistre le service worker (production uniquement : en développement,
// le service worker gênerait le rechargement à chaud et le cache de Next).
export default function PwaRegister() {
  useEffect(() => {
    if (process.env.NODE_ENV !== 'production') return;
    if (!('serviceWorker' in navigator)) return;
    navigator.serviceWorker.register('/sw.js').catch(() => {
      // Échec silencieux : l'application reste utilisable sans mode hors ligne.
    });
  }, []);

  return null;
}
