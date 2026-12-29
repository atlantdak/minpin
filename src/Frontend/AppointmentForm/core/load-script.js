const scripts = new Map();

/** Loads a script once; after a failure it can be tried again. */
export function loadScript(url, timeout) {
  if (!scripts.has(url)) {
    scripts.set(url, new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.async = true;
      script.src = url;
      const timer = setTimeout(() => script.onerror(), timeout);
      script.onload = () => { clearTimeout(timer); resolve(); };
      script.onerror = () => {
        clearTimeout(timer);
        scripts.delete(url);
        script.remove();
        reject(new Error(`The script did not load: ${url}`));
      };
      document.head.appendChild(script);
    }));
  }
  return scripts.get(url);
}

export function forgetScript(url) {
  scripts.delete(url);
}
