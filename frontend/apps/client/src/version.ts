/** Stamped at build time by build/appVersion.ts (1.0.<commit count>, short commit hash). */
declare const __APP_VERSION__: string
declare const __APP_BUILD__: string
declare const __APP_DATE__: string

export const APP_VERSION: string = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : 'dev'
export const APP_BUILD: string = typeof __APP_BUILD__ !== 'undefined' ? __APP_BUILD__ : ''
export const APP_DATE: string = typeof __APP_DATE__ !== 'undefined' ? __APP_DATE__ : ''
