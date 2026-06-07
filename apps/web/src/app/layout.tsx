import type { Metadata } from "next";
import { Inter } from "next/font/google";
import "./globals.css";
import { Providers } from "./providers";

const inter = Inter({
  subsets: ["latin"],
  variable: "--font-inter",
  display: "swap",
});

export const metadata: Metadata = {
  title: "Lume Galicia - Monitorización de Incendios",
  description:
    "Plataforma de monitorización y reporte ciudadano de incendios forestales en Galicia. Ayuda a la detección temprana y protección de nuestros montes.",
  keywords: [
    "incendios forestales",
    "Galicia",
    "monitorización",
    "reporte ciudadano",
    "lume",
    "montes",
  ],
  authors: [{ name: "Lume Galicia" }],
  openGraph: {
    title: "Lume Galicia - Monitorización de Incendios",
    description:
      "Plataforma de monitorización y reporte ciudadano de incendios forestales en Galicia.",
    type: "website",
    locale: "gl_ES",
  },
};

export default function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <html lang="gl" className={`${inter.variable} dark`}>
      <body className="min-h-screen bg-gray-950 font-sans text-gray-100 antialiased">
        <Providers>{children}</Providers>
      </body>
    </html>
  );
}
