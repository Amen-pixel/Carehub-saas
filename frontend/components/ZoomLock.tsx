'use client';

import { useEffect } from 'react';

// Verrouillage total du zoom (comportement d'application native installée) :
// - pincement tactile (gesturestart / gesturchange de Safari, touchmove à 2 doigts)
// - molette + Ctrl (zoom navigateur sur ordinateurs tactiles)
// - raccourcis clavier Ctrl + / − / 0
// Le défilement vertical et horizontal reste inchangé.
export default function ZoomLock() {
  useEffect(() => {
    const prevent = (e: Event) => e.preventDefault();

    // Safari iOS : événements gestuels propriétaires du pincement
    const gestureOpts: AddEventListenerOptions = { passive: false };
    document.addEventListener('gesturestart', prevent, gestureOpts);
    document.addEventListener('gesturechange', prevent, gestureOpts);
    document.addEventListener('gestureend', prevent, gestureOpts);

    // Pincement tactile générique : deux doigts qui s'écartent/se rapprochent
    const onTouchMove = (e: TouchEvent) => {
      if (e.touches.length > 1) e.preventDefault();
    };
    document.addEventListener('touchmove', onTouchMove, { passive: false });

    // Molette + Ctrl sur ordinateurs tactiles
    const onWheel = (e: WheelEvent) => {
      if (e.ctrlKey) e.preventDefault();
    };
    document.addEventListener('wheel', onWheel, { passive: false });

    // Raccourcis de zoom du navigateur
    const onKey = (e: KeyboardEvent) => {
      if (!e.ctrlKey && !e.metaKey) return;
      const k = e.key.toLowerCase();
      if (k === '+' || k === '=' || k === '-' || k === '0') e.preventDefault();
    };
    document.addEventListener('keydown', onKey);

    return () => {
      document.removeEventListener('gesturestart', prevent);
      document.removeEventListener('gesturechange', prevent);
      document.removeEventListener('gestureend', prevent);
      document.removeEventListener('touchmove', onTouchMove);
      document.removeEventListener('wheel', onWheel);
      document.removeEventListener('keydown', onKey);
    };
  }, []);

  return null;
}
