import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import type { Design } from '../useDesign';

export interface InspectorProps {
  design: Design;
  /** The email in the preview. */
  email: EmailCatalogItem;
  /** Changes with a notice that offers "Undo". */
  change: (changes: SettingsValues, notice: string) => void;
}
