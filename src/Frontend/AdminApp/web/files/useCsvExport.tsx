import React, { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { IconDownload, IconX } from '@web/components/ui/Icons';
import { useOptionalAppNotices } from '@web/providers/NoticesProvider';
import type { CsvFile } from '@core/csv/exportCsv';
import { saveCsv } from './saveFile';

interface Texts {
  done: (count: number) => string;
  failed: string;
}

/** The "Export CSV" action of a list; while the file is made, the same button cancels it. */
export function useCsvExport(load: (signal: AbortSignal) => Promise<CsvFile>, fileName: () => string, texts: Texts, unavailable: boolean) {
  const notices = useOptionalAppNotices();
  const [isExporting, setIsExporting] = useState(false);
  const running = useRef<AbortController | null>(null);
  useEffect(() => () => running.current?.abort(), []);

  async function start(): Promise<void> {
    const controller = new AbortController();
    running.current = controller;
    setIsExporting(true);
    try {
      const { parts, count } = await load(controller.signal);
      controller.signal.throwIfAborted();
      saveCsv(parts, fileName());
      notices?.addNotice({ status: 'success', content: texts.done(count) });
    } catch {
      notices?.addNotice(controller.signal.aborted
        ? { status: 'info', content: __('Export cancelled. No file was saved.', 'minpin') }
        : { status: 'error', content: texts.failed });
    } finally {
      running.current = null;
      setIsExporting(false);
    }
  }

  return {
    label: isExporting ? __('Cancel export', 'minpin') : __('Export CSV', 'minpin'),
    icon: isExporting ? <IconX size={14} /> : <IconDownload size={14} />,
    onClick: () => { if (running.current) running.current.abort(); else void start(); },
    disabled: !isExporting && unavailable,
  };
}
