import type { Config } from "tailwindcss";

const config: Config = {
  content: [
    "./src/**/*.{js,ts,jsx,tsx,mdx}",
    "./src/app/**/*.{js,ts,jsx,tsx,mdx}",
    "./src/components/**/*.{js,ts,jsx,tsx,mdx}",
  ],
  theme: {
    extend: {
      colors: {
        forest: {
          50: "#f0f7f0",
          100: "#dbefdb",
          200: "#b9dfb9",
          300: "#8ac88a",
          400: "#5caa5c",
          500: "#3d8e3d",
          600: "#2d702d",
          700: "#265a26",
          800: "#214821",
          900: "#1c3b1c",
          950: "#0d210d",
        },
        danger: {
          50: "#fef2f2",
          100: "#ffe1e1",
          200: "#ffc8c8",
          300: "#ffa3a3",
          400: "#fd6f6f",
          500: "#f53f3f",
          600: "#e32424",
          700: "#bf1a1a",
          800: "#9e1a1a",
          900: "#831c1c",
          950: "#470808",
        },
        heat: {
          50: "#fff7ed",
          100: "#ffedd5",
          200: "#ffd6a8",
          300: "#ffba70",
          400: "#ff9336",
          500: "#ff6f0f",
          600: "#f05305",
          700: "#c73c06",
          800: "#9e310d",
          900: "#7f2a0e",
          950: "#451204",
        },
        gray: {
          850: "#1a1f2e",
          900: "#131824",
          950: "#0b0f19",
        },
      },
      fontFamily: {
        sans: [
          "Inter",
          "system-ui",
          "-apple-system",
          "Segoe UI",
          "Roboto",
          "Helvetica Neue",
          "Arial",
          "sans-serif",
        ],
        mono: ["JetBrains Mono", "Fira Code", "monospace"],
      },
      boxShadow: {
        glow: "0 0 15px rgba(245, 63, 63, 0.4)",
        "glow-sm": "0 0 8px rgba(245, 63, 63, 0.3)",
      },
      animation: {
        "pulse-slow": "pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite",
        "fade-in": "fadeIn 0.3s ease-out",
        "slide-up": "slideUp 0.3s ease-out",
      },
      keyframes: {
        fadeIn: {
          "0%": { opacity: "0" },
          "100%": { opacity: "1" },
        },
        slideUp: {
          "0%": { opacity: "0", transform: "translateY(10px)" },
          "100%": { opacity: "1", transform: "translateY(0)" },
        },
      },
    },
  },
  plugins: [],
};

export default config;
