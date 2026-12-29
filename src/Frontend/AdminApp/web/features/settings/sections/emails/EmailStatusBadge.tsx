import * as React from 'react';
import { Badge } from '@web/components/ui/Badge';
import { statusLabel, type EmailStatus } from './emailStatus';

export function EmailStatusBadge({ status }: { status: EmailStatus }) {
  const known = status === 'sends' || status === 'off';
  return (
    <Badge tone={status === 'sends' ? 'success' : 'neutral'} withDot={known}>
      {statusLabel(status)}
    </Badge>
  );
}
