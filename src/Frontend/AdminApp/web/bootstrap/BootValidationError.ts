export class BootValidationError extends Error {
  constructor(
    public readonly missingInJs: string[],
    public readonly missingInPhp: string[],
    public readonly viewMismatches?: Array<{ module: string; missingInJs: string[]; missingInPhp: string[] }>,
  ) {
    const modulePart =
      `Missing JS descriptors for PHP-registered modules: [${missingInJs.join(', ') || 'none'}]. ` +
      `Missing PHP registry entries for JS descriptors: [${missingInPhp.join(', ') || 'none'}].`;

    const viewPart = viewMismatches && viewMismatches.length > 0
      ? ' View mismatches: ' + viewMismatches.map(v =>
          `module "${v.module}" — missing in JS: [${v.missingInJs.join(', ') || 'none'}], missing in PHP: [${v.missingInPhp.join(', ') || 'none'}]`
        ).join('; ') + '.'
      : '';

    super(`MinPin runtime cross-check failed. ${modulePart}${viewPart} Rebuild the bundle or update the PHP contributors to match.`);
    this.name = 'BootValidationError';
  }
}
