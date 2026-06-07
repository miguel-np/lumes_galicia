# Next.js Frontend Skill — Lume Galicia

## Context

The frontend is a **Next.js 14 / TypeScript 5.x** application under `apps/web/`. It provides a public dashboard with MapLibre-based wildfire visualization, citizen report submission forms, and an admin moderation panel. Tailwind CSS is used for all styling.

---

## App Router Routing Patterns

```
apps/web/src/app/
├── layout.tsx              # Root layout (providers, metadata)
├── page.tsx                # Home page (public map dashboard)
├── report/
│   └── page.tsx            # Submit report form (authenticated)
├── moderacion/
│   ├── page.tsx            # Moderation queue (ROLE_MODERATOR)
│   └── [id]/
│       └── page.tsx        # Single report review
├── auth/
│   ├── login/
│   │   └── page.tsx        # Login page
│   └── registro/
│       └── page.tsx        # Registration page
└── api/
    └── auth/
        └── [...nextauth]/
            └── route.ts    # NextAuth.js route handler
```

**Rules:**
- Use layout files for shared UI (nav, footer) and providers.
- Nested layouts for section-specific UI (e.g., moderation sidebar).
- `loading.tsx` for Suspense boundaries on every page with data fetching.
- `error.tsx` for error boundaries on every route segment.
- `not-found.tsx` for 404 pages.

## Server vs Client Components

```tsx
// ✅ Server Component (default — no directive needed)
import { MapServer } from '@/components/map/map-server';

export default async function HomePage() {
  const fires = await fetchFires(); // Server-side fetch

  return (
    <main className="flex h-screen">
      <Sidebar fires={fires} />
      <MapServer fires={fires} />
    </main>
  );
}

// ✅ Client Component (with 'use client' directive)
'use client';

import { useState } from 'react';
import maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

export function FireMap({ fires }: { fires: FireSummary[] }) {
  const [map, setMap] = useState<maplibregl.Map | null>(null);

  // MapLibre requires browser APIs → must be client component
  return <div ref={mapContainer} className="w-full h-full" />;
}
```

**When to add `'use client'`:**
- Using `useState`, `useEffect`, `useRef`, or any React hook.
- `onClick`, `onSubmit`, or any event handler.
- Accessing `window`, `document`, `navigator`, or any browser API.
- Using MapLibre GL JS (requires canvas + WebGL).
- Using React Hook Form or any interactive form library.

**Keep server-side when:**
- Fetching data from the API (can do it directly on the server).
- Rendering static content or content that only depends on props/params.
- Wrapping client components in server boundaries for better performance.

## API Integration Patterns

```tsx
// apps/web/src/lib/api.ts — centralized fetch wrapper
const API_BASE = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8080/api/v1';

interface FetchOptions extends RequestInit {
  token?: string;
}

export async function apiFetch<T>(path: string, options: FetchOptions = {}): Promise<T> {
  const { token, ...fetchOptions } = options;

  const headers: HeadersInit = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
    ...fetchOptions.headers,
  };

  const response = await fetch(`${API_BASE}${path}`, {
    ...fetchOptions,
    headers,
  });

  if (!response.ok) {
    if (response.status === 401) {
      throw new UnauthorizedError();
    }
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body.message ?? 'Error desconocido');
  }

  return response.json();
}
```

**Server-side fetching (in Server Components):**

```tsx
async function fetchFires(): Promise<FireSummary[]> {
  const res = await fetch(`${API_BASE}/fires`, { next: { revalidate: 60 } }); // ISR 60s
  return res.json();
}
```

**Client-side fetching (in 'use client' components):**

```tsx
import { useSession } from 'next-auth/react';
import useSWR from 'swr';
import { apiFetch } from '@/lib/api';

export function useFires() {
  const { data: session } = useSession();
  return useSWR('/fires', (path) => apiFetch<FireSummary[]>(path, { token: session?.accessToken }));
}
```

Use **SWR** for client-side data fetching — it handles caching, revalidation, and error states automatically.

## Auth Flow with NextAuth.js

```tsx
// apps/web/src/lib/auth.ts
import NextAuth from 'next-auth';
import CredentialsProvider from 'next-auth/providers/credentials';

export const { handlers, auth, signIn, signOut } = NextAuth({
  providers: [
    CredentialsProvider({
      name: 'credentials',
      credentials: {
        email: { label: 'Email', type: 'email' },
        password: { label: 'Contrasinal', type: 'password' },
      },
      async authorize(credentials) {
        const res = await fetch(`${API_BASE}/auth/login`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(credentials),
        });
        if (!res.ok) return null;
        const data = await res.json();
        return { id: data.id, email: data.email, name: data.name, accessToken: data.token };
      },
    }),
  ],
  callbacks: {
    async jwt({ token, user }) {
      if (user) { token.accessToken = user.accessToken; }
      return token;
    },
    async session({ session, token }) {
      session.accessToken = token.accessToken as string;
      return session;
    },
  },
  pages: { signIn: '/auth/login' },
});
```

## MapLibre Integration Patterns

```tsx
'use client';

import { useEffect, useRef, useState } from 'react';
import maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

const MAP_STYLE = process.env.NEXT_PUBLIC_MAP_STYLE_URL ?? 'https://tiles.openfreemap.org/styles/liberty';

interface FireMapProps {
  fires: FireSummary[];
  center?: [number, number];
  zoom?: number;
}

export function FireMap({ fires, center = [-7.86, 42.34], zoom = 8 }: FireMapProps) {
  const mapContainer = useRef<HTMLDivElement>(null);
  const mapRef = useRef<maplibregl.Map | null>(null);

  useEffect(() => {
    if (mapRef.current || !mapContainer.current) return;

    const map = new maplibregl.Map({
      container: mapContainer.current,
      style: MAP_STYLE,
      center,
      zoom,
    });

    map.addControl(new maplibregl.NavigationControl(), 'bottom-right');
    mapRef.current = map;

    return () => { map.remove(); mapRef.current = null; };
  }, [center, zoom]);

  useEffect(() => {
    const map = mapRef.current;
    if (!map) return;

    // Add/update fire markers
  }, [fires]);

  return <div ref={mapContainer} className="w-full h-full min-h-[400px]" />;
}
```

**MapLibre rules:**
- Always use a free tile source (OpenFreeMap, Protomaps, or self-hosted). Never require a Mapbox token.
- MapLibre component must be a client component (`'use client'` since it needs the DOM).
- Lazy-load the map component with `next/dynamic` and `ssr: false` to avoid hydration errors.
- Cluster fire markers when zoomed out; show individual markers when zoomed in.

## Tailwind Conventions

```tsx
// Use Tailwind utility classes exclusively
<button className="bg-red-600 hover:bg-red-700 text-white font-medium py-2 px-4 rounded-lg transition-colors">
  Reportar lume
</button>

// Responsive breakpoints
<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">

// Dark mode via class strategy (if implemented later)
<div className="bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
```

**Rules:**
- No CSS modules, no styled-components, no inline styles.
- Use project custom theme colors via `tailwind.config.ts` (e.g., `bg-galicia-green`, `text-fire-red`).
- Responsive first: design for mobile, scale up.
- Use Tailwind's `group`, `peer`, and arbitrary values (e.g., `w-[320px]`) sparingly.

## Common Pitfalls to Avoid

- Do NOT add `'use client'` to layout.tsx unless absolutely necessary.
- Do NOT import server-only code (DB queries, filesystem) in client components.
- Do NOT expose API tokens or secrets in client code — use `NEXT_PUBLIC_` prefix only for public values.
- Do NOT use `any` in TypeScript — define proper types.
- Do NOT use `useEffect` for data fetching in client components — use SWR.
- Do NOT import MapLibre GL in a Server Component — it will crash at build time.
- Do NOT forget `loading.tsx` and `error.tsx` for every route with async data.
