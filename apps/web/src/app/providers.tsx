"use client";

import { SessionProvider } from "next-auth/react";
import { Toaster } from "react-hot-toast";
import ErrorBoundary from "@/components/ErrorBoundary";

export function Providers({ children }: { children: React.ReactNode }) {
  return (
    <ErrorBoundary>
      <SessionProvider refetchInterval={60} refetchOnWindowFocus>
        {children}
        <Toaster
          position="top-right"
          toastOptions={{
            duration: 4000,
            style: {
              background: "#1f2937",
              color: "#f3f4f6",
              border: "1px solid #374151",
              borderRadius: "0.75rem",
              fontSize: "0.875rem",
            },
            success: {
              iconTheme: {
                primary: "#22c55e",
                secondary: "#1f2937",
              },
            },
            error: {
              iconTheme: {
                primary: "#ef4444",
                secondary: "#1f2937",
              },
            },
          }}
        />
      </SessionProvider>
    </ErrorBoundary>
  );
}
