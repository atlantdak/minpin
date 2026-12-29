/**
 * useBatchAction — M1.9
 *
 * Orchestrates a batch operation across multiple booking IDs.
 * Features:
 *  - Progress tracking: {done, total}
 *  - AbortController support for cancelling remaining requests
 *  - Per-ID failure tracking
 *  - Returns {succeeded: number[], failed: Array<{id, error}>} when done
 */
import { useState, useRef, useCallback } from 'react';

export interface BatchProgress {
  done: number;
  total: number;
}

export interface BatchResult {
  succeeded: number[];
  failed: Array<{ id: number; error: string }>;
}

export interface BatchActionHook {
  isRunning: boolean;
  progress: BatchProgress | null;
  run: (ids: number[], fn: (id: number, signal: AbortSignal) => Promise<void>) => Promise<BatchResult>;
  abort: () => void;
}

export function useBatchAction(): BatchActionHook {
  const [isRunning, setIsRunning] = useState(false);
  const [progress, setProgress] = useState<BatchProgress | null>(null);
  const controllerRef = useRef<AbortController | null>(null);

  const abort = useCallback(() => {
    controllerRef.current?.abort();
  }, []);

  const run = useCallback(async (
    ids: number[],
    fn: (id: number, signal: AbortSignal) => Promise<void>,
  ): Promise<BatchResult> => {
    const controller = new AbortController();
    controllerRef.current = controller;

    setIsRunning(true);
    setProgress({ done: 0, total: ids.length });

    const succeeded: number[] = [];
    const failed: Array<{ id: number; error: string }> = [];

    for (const id of ids) {
      if (controller.signal.aborted) {
        break;
      }
      try {
        await fn(id, controller.signal);
        succeeded.push(id);
      } catch (e) {
        const message = e instanceof Error ? e.message : String(e);
        failed.push({ id, error: message });
      }
      setProgress((prev) => prev ? { done: prev.done + 1, total: prev.total } : null);
    }

    setIsRunning(false);
    setProgress(null);
    controllerRef.current = null;

    return { succeeded, failed };
  }, []);

  return { isRunning, progress, run, abort };
}
