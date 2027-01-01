'use client';

import { Component, type ReactNode } from 'react';
import Button from '@/components/ui/Button';

interface ErrorBoundaryProps {
  children: ReactNode;
  fallback?: ReactNode;
}

interface ErrorBoundaryState {
  hasError: boolean;
  error: Error | null;
}

export default class ErrorBoundary extends Component<ErrorBoundaryProps, ErrorBoundaryState> {
  constructor(props: ErrorBoundaryProps) {
    super(props);
    this.state = { hasError: false, error: null };
  }

  static getDerivedStateFromError(error: Error): ErrorBoundaryState {
    return { hasError: true, error };
  }

  handleReset = () => {
    this.setState({ hasError: false, error: null });
  };

  render() {
    if (this.state.hasError) {
      if (this.props.fallback) return this.props.fallback;

      return (
        <div className="flex min-h-[400px] flex-col items-center justify-center gap-4 rounded-xl border border-gray-800 bg-gray-900/80 p-8 text-center backdrop-blur-xs">
          <div className="rounded-full bg-danger-900/30 p-3">
            <svg className="h-8 w-8 text-danger-400" fill="none" viewBox="0 0 24 24" strokeWidth={1.5} stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
          </div>
          <div>
            <h2 className="text-lg font-semibold text-gray-100">Produciuse un erro</h2>
            <p className="mt-1 text-sm text-gray-400">{this.state.error?.message ?? 'Algo saíu mal'}</p>
          </div>
          <Button variant="secondary" onClick={this.handleReset}>
            Tentar de novo
          </Button>
        </div>
      );
    }

    return this.props.children;
  }
}
