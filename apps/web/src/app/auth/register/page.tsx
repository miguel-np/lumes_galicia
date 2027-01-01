"use client";

import { useState } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { useRouter } from "next/navigation";
import Link from "next/link";
import toast from "react-hot-toast";
import Button from "@/components/ui/Button";

const registerSchema = z
  .object({
    email: z
      .string()
      .min(1, "O email é obrigatorio")
      .email("O formato do email non é válido"),
    password: z
      .string()
      .min(1, "O contrasinal é obrigatorio")
      .min(8, "O contrasinal debe ter polo menos 8 caracteres"),
    confirmPassword: z
      .string()
      .min(1, "Confirma o contrasinal"),
  })
  .refine((data) => data.password === data.confirmPassword, {
    message: "Os contrasinais non coinciden",
    path: ["confirmPassword"],
  });

type RegisterFormData = z.infer<typeof registerSchema>;

const API_BASE = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";

export default function RegisterPage() {
  const router = useRouter();
  const [error, setError] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(false);

  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<RegisterFormData>({
    resolver: zodResolver(registerSchema),
    defaultValues: { email: "", password: "", confirmPassword: "" },
  });

  const onSubmit = async (data: RegisterFormData) => {
    setError(null);
    setIsLoading(true);

    try {
      const response = await fetch(`${API_BASE}/api/auth/register`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          email: data.email,
          password: data.password,
        }),
      });

      const result = await response.json();

      if (!response.ok) {
        setError(
          (result as { error?: string; message?: string })?.error ||
            (result as { message?: string })?.message ||
            "Erro ao crear a conta",
        );
        return;
      }

      toast.success("Conta creada correctamente. Inicia sesión.");
      router.push("/auth/login");
    } catch {
      setError("Erro de conexión. Comproba a túa rede e téntao de novo.");
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <main className="flex min-h-screen items-center justify-center bg-gray-950 px-4">
      <div className="w-full max-w-md">
        <div className="mb-8 text-center">
          <Link href="/" className="inline-flex items-center gap-2.5">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-forest-600">
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-6 w-6 text-white"
                viewBox="0 0 24 24"
                fill="currentColor"
              >
                <path d="M17.66 11.2C17.43 10.9 17.15 10.64 16.89 10.38C16.22 9.78 15.46 9.35 14.82 8.72C13.33 7.26 13 4.85 13.95 3C13 3.23 12.17 3.75 11.46 4.32C8.87 6.4 7.85 10.07 9.07 13.22C9.11 13.32 9.15 13.42 9.15 13.55C9.15 13.77 9 13.97 8.8 14.05C8.57 14.15 8.33 14.09 8.14 13.93C8.08 13.88 8.04 13.83 8 13.76C6.87 12.33 6.69 10.28 7.45 8.64C5.78 10 4.87 12.3 5 14.47C5.06 14.97 5.12 15.47 5.29 15.97C5.43 16.57 5.7 17.17 6 17.7C7.08 19.43 8.95 20.55 10.89 20.5C12.5 20.45 14.05 19.4 14.78 17.95C15.24 17.05 15.38 16.04 15.5 15.05C15.62 14.06 15.72 13.06 16.08 12.13C16.5 11.04 17.24 10.41 17.66 11.2Z" />
              </svg>
            </div>
            <span className="text-xl font-bold text-white">
              Lume<span className="text-forest-400">Galicia</span>
            </span>
          </Link>
        </div>

        <div className="glass-panel-solid p-6">
          <h1 className="mb-6 text-center text-lg font-semibold text-gray-100">
            Crear conta
          </h1>

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <div>
              <label
                htmlFor="email"
                className="mb-1.5 block text-sm text-gray-400"
              >
                Correo electrónico
              </label>
              <input
                id="email"
                type="email"
                autoComplete="email"
                autoFocus
                className="w-full rounded-xl border border-gray-700 bg-gray-900 px-4 py-2.5 text-sm text-gray-100 placeholder-gray-600 transition-colors focus:border-forest-500 focus:outline-hidden focus:ring-1 focus:ring-forest-500"
                placeholder="correo@exemplo.gal"
                {...register("email")}
              />
              {errors.email && (
                <p className="mt-1 text-xs text-red-400 animate-fade-in">
                  {errors.email.message}
                </p>
              )}
            </div>

            <div>
              <label
                htmlFor="password"
                className="mb-1.5 block text-sm text-gray-400"
              >
                Contrasinal
              </label>
              <input
                id="password"
                type="password"
                autoComplete="new-password"
                className="w-full rounded-xl border border-gray-700 bg-gray-900 px-4 py-2.5 text-sm text-gray-100 placeholder-gray-600 transition-colors focus:border-forest-500 focus:outline-hidden focus:ring-1 focus:ring-forest-500"
                placeholder="Mínimo 8 caracteres"
                {...register("password")}
              />
              {errors.password && (
                <p className="mt-1 text-xs text-red-400 animate-fade-in">
                  {errors.password.message}
                </p>
              )}
            </div>

            <div>
              <label
                htmlFor="confirmPassword"
                className="mb-1.5 block text-sm text-gray-400"
              >
                Confirmar contrasinal
              </label>
              <input
                id="confirmPassword"
                type="password"
                autoComplete="new-password"
                className="w-full rounded-xl border border-gray-700 bg-gray-900 px-4 py-2.5 text-sm text-gray-100 placeholder-gray-600 transition-colors focus:border-forest-500 focus:outline-hidden focus:ring-1 focus:ring-forest-500"
                {...register("confirmPassword")}
              />
              {errors.confirmPassword && (
                <p className="mt-1 text-xs text-red-400 animate-fade-in">
                  {errors.confirmPassword.message}
                </p>
              )}
            </div>

            {error && (
              <div className="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-400 animate-fade-in">
                <div className="flex items-start gap-2">
                  <svg
                    xmlns="http://www.w3.org/2000/svg"
                    className="mt-0.5 h-4 w-4 shrink-0"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                  >
                    <path
                      fillRule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                      clipRule="evenodd"
                    />
                  </svg>
                  <span>{error}</span>
                </div>
              </div>
            )}

            <Button
              type="submit"
              variant="primary"
              size="lg"
              className="w-full"
              isLoading={isLoading}
            >
              Crear conta
            </Button>
          </form>
        </div>

        <p className="mt-6 text-center text-xs text-gray-300">
          Xa tes conta?{" "}
          <Link
            href="/auth/login"
            className="text-forest-400 underline underline-offset-2 hover:text-forest-300 transition-colors"
          >
            Inicia sesión
          </Link>
        </p>
      </div>
    </main>
  );
}
