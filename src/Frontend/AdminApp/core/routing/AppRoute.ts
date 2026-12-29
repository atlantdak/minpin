export interface AppRoute {
  module: string;
  view: string;
  tab: string | null;
  entityId: number | null;
  params: Record<string, string>;
}

export interface AppRoutePatch {
  module?: string;
  view?: string;
  tab?: string | null;
  entityId?: number | null;
  params?: Record<string, string>;
}
