/**
 * The address of a MinPin REST route. With plain permalinks the root is
 * ".../index.php?rest_route=/", so the path's own query continues it.
 */
export function restUrl(restRoot: string, path: string): string {
  return restRoot.replace(/\/$/, '') + '/minpin/v1'
    + (restRoot.includes('?') ? path.replace('?', '&') : path);
}
