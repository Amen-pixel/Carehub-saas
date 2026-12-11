'use client';

import { useEffect, useState } from 'react';
import { useTheme } from 'next-themes';

/** Bouton de bascule clair/sombre (next-themes). */
export default function ThemeToggle({ className = 'btn' }: { className?: string }) {
  const { resolvedTheme, setTheme } = useTheme();
  const [mounted, setMounted] = useState(false);

  useEffect(() => setMounted(true), []);

  const isDark = mounted && resolvedTheme === 'dark';

  return (
    <button
      type="button"
      className={className}
      onClick={() => setTheme(isDark ? 'light' : 'dark')}
      aria-label={isDark ? 'Passer en mode clair' : 'Passer en mode sombre'}
      title={isDark ? 'Mode clair' : 'Mode sombre'}
    >
      {mounted ? (isDark ? '☀ Clair' : '☾ Sombre') : 'Thème'}
    </button>
  );
}
