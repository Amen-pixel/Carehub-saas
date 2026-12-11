'use client';

import { ThemeProvider } from 'next-themes';

/**
 * Pilotage des thèmes via l'attribut `data-theme` sur <html>
 * (variables CSS --bg-main, --primary… dans globals.css),
 * avec détection de la préférence système par défaut.
 */
export default function Providers({ children }: { children: React.ReactNode }) {
  return (
    <ThemeProvider attribute="data-theme" defaultTheme="system" enableSystem disableTransitionOnChange>
      {children}
    </ThemeProvider>
  );
}
