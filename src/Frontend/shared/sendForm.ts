/** Sends a form with files. XMLHttpRequest and not fetch: fetch cannot tell how much is sent. */
export interface Sending {
  done: Promise<Record<string, unknown>>;
  cancel: () => void;
}

export interface SendingError {
  /** 0: no answer. */
  status: number;
  /** The words of the server; empty when it said nothing usable. */
  message: string;
}

export function sendForm(
  url: string,
  form: FormData,
  onProgress: (sent: number) => void,
  headers: Record<string, string> = {},
): Sending {
  const xhr = new XMLHttpRequest();
  const done = new Promise<Record<string, unknown>>((resolve, reject) => {
    const fail = (message = '') => reject({ status: xhr.status, message } satisfies SendingError);
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); };
    xhr.onerror = () => fail();
    xhr.onload = () => {
      let answer: Record<string, unknown> | null = null;
      try {
        answer = JSON.parse(xhr.responseText);
      } catch {
        // A page of the web server and not an answer of WordPress.
      }
      if (xhr.status >= 200 && xhr.status < 300 && answer) resolve(answer);
      else fail(typeof answer?.message === 'string' ? answer.message : '');
    };
  });
  xhr.open('POST', url);
  Object.entries(headers).forEach(([name, value]) => xhr.setRequestHeader(name, value));
  xhr.send(form);
  return { done, cancel: () => xhr.abort() };
}
