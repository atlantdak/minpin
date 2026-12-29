// One picture from the WordPress Media Library (`wp.media`, which the admin
// page loads for those who may upload files). Only kinds email apps can show.
import { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';

export interface PickedPicture {
  id: number;
  url: string;
  width: number | null;
  height: number | null;
  mime: string;
  /** File name, e.g. "logo.png". */
  name: string;
}

export interface MediaPickerOptions {
  /** Title of the Media Library window. */
  title: string;
  /** Its confirm button. */
  button: string;
  onPick: (picture: PickedPicture) => void;
  onError: (message: string) => void;
  /** What to say about an SVG; null: the same as about any other file. */
  svgError?: string;
}

export interface MediaPicker {
  /** False: the user may not upload files, so WordPress did not load the library. */
  available: boolean;
  /** `currentId` opens the library with that picture chosen. */
  open: (currentId?: number) => void;
}

const PICTURE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

interface Attachment {
  id: number;
  fetch: () => PromiseLike<unknown> | void;
  toJSON?: () => Record<string, unknown>;
}
interface MediaSelection {
  first: () => { toJSON: () => Record<string, unknown> } | undefined;
  add: (items: Attachment[]) => void;
}
interface MediaFrame {
  on: (event: string, handler: () => void) => unknown;
  open: () => void;
  state: () => { get: (key: 'selection') => MediaSelection };
}
interface WpMedia {
  (options: Record<string, unknown>): MediaFrame;
  attachment: (id: number) => Attachment;
}

const wpMedia = (): WpMedia | undefined => (window as unknown as { wp?: { media?: WpMedia } }).wp?.media;

/** Settings keep only the id of a picture; the ones chosen on this page are remembered here. */
const known = new Map<number, PickedPicture>();

export function knownPicture(id: number): PickedPicture | undefined {
  return known.get(id);
}

const size = (value: unknown): number | null => (typeof value === 'number' && value > 0 ? value : null);

function pictureFrom(file: Record<string, unknown>): PickedPicture {
  const picture: PickedPicture = {
    id: Number(file.id),
    url: String(file.url ?? ''),
    width: size(file.width),
    height: size(file.height),
    mime: String(file.mime ?? ''),
    name: String(file.filename ?? ''),
  };
  known.set(picture.id, picture);
  return picture;
}

/** The picture with this id: chosen on this page or read from the Media Library; null while unknown. */
export function usePicture(id: number): PickedPicture | null {
  const [, setLoaded] = useState(0);
  useEffect(() => {
    const media = wpMedia();
    if (id <= 0 || known.has(id) || !media) return;
    const file = media.attachment(id);
    void Promise.resolve(file.fetch()).then(
      () => {
        const data = file.toJSON?.();
        if (!data?.url) return;
        pictureFrom(data);
        setLoaded(id);
      },
      () => undefined, // deleted: shown by its number
    );
  }, [id]);
  return known.get(id) ?? null;
}

export function useMediaPicker(options: MediaPickerOptions): MediaPicker {
  const latest = useRef(options);
  latest.current = options;

  const open = (currentId = 0) => {
    const media = wpMedia();
    if (!media) return;
    const { title, button } = latest.current;
    const frame = media({ title, button: { text: button }, library: { type: PICTURE_TYPES }, multiple: false });

    frame.on('open', () => {
      if (currentId <= 0) return;
      const current = media.attachment(currentId);
      current.fetch();
      frame.state().get('selection').add([current]);
    });
    frame.on('select', () => {
      const file = frame.state().get('selection').first()?.toJSON();
      if (!file) return;
      const mime = String(file.mime ?? '');
      // The window lists pictures of these kinds, but takes any upload.
      if (!PICTURE_TYPES.includes(mime)) {
        latest.current.onError(
          (mime === 'image/svg+xml' && latest.current.svgError)
            || __('Choose a PNG, JPG, GIF or WebP image from the Media Library.', 'minpin'),
        );
        return;
      }
      latest.current.onPick(pictureFrom(file));
    });
    frame.open();
  };

  return { available: wpMedia() !== undefined, open };
}
