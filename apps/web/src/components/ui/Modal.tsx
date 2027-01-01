"use client";

import { useEffect, useId, useRef, type ReactNode } from "react";

interface ModalProps {
  isOpen: boolean;
  onClose: () => void;
  title?: string;
  children: ReactNode;
  footer?: ReactNode;
  size?: "sm" | "md" | "lg" | "xl";
  closeOnOverlay?: boolean;
}

const sizeClasses = {
  sm: "max-w-sm",
  md: "max-w-lg",
  lg: "max-w-2xl",
  xl: "max-w-4xl",
};

export default function Modal({
  isOpen,
  onClose,
  title,
  children,
  footer,
  size = "md",
  closeOnOverlay = true,
}: ModalProps) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const titleRef = useRef<HTMLHeadingElement>(null);
  const titleId = useId();

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!isOpen || !dialog) return;
    const previouslyFocused = document.activeElement;
    const previousOverflow = document.body.style.overflow;
    dialog.showModal();
    titleRef.current?.focus();
    document.body.style.overflow = "hidden";

    return () => {
      dialog.close();
      document.body.style.overflow = previousOverflow;
      const target = previouslyFocused instanceof HTMLElement && previouslyFocused !== document.body && previouslyFocused.isConnected
        ? previouslyFocused
        : document.querySelector<HTMLElement>("main h1, nav h1");
      target?.focus({ preventScroll: true });
    };
  }, [isOpen]);

  return (
    <dialog
      ref={dialogRef}
      aria-labelledby={title ? titleId : undefined}
      aria-label={title ? undefined : "Diálogo"}
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
      onClick={(event) => {
        if (closeOnOverlay && event.target === event.currentTarget) onClose();
      }}
      className={`fixed inset-0 m-auto max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] overflow-hidden rounded-xl border border-gray-700 bg-gray-900 p-0 text-gray-100 shadow-2xl backdrop:bg-black/70 ${sizeClasses[size]}`}
    >
      {isOpen && (
        <div className="flex max-h-[calc(100dvh-1rem)] flex-col">
          {title && (
            <div className="flex shrink-0 items-center justify-between border-b border-gray-700/50 px-4 py-2 sm:px-6">
              <h2 ref={titleRef} id={titleId} tabIndex={-1} className="text-lg font-semibold text-gray-100">{title}</h2>
              <button
                onClick={onClose}
                className="grid size-11 shrink-0 place-items-center rounded-lg text-gray-400 transition-colors hover:bg-gray-800 hover:text-gray-200 focus-ring"
                aria-label="Pechar"
              >
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  className="h-5 w-5"
                  viewBox="0 0 20 20"
                  fill="currentColor"
                >
                  <path
                    fillRule="evenodd"
                    d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                    clipRule="evenodd"
                  />
                </svg>
              </button>
            </div>
          )}
          <div className="min-h-0 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6">
            {children}
          </div>
          {footer && (
            <div className="flex shrink-0 items-center justify-end gap-3 border-t border-gray-700/50 px-4 py-2 sm:px-6">
              {footer}
            </div>
          )}
        </div>
      )}
    </dialog>
  );
}
