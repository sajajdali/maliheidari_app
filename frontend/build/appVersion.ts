import { execSync } from 'node:child_process'
import type { Plugin } from 'vite'

/**
 * App version stamped at build time (the server builds after every `git pull`):
 *   version = 1.0.<number of commits>  → goes up by one with every push
 *   build   = short commit hash        → what the update check compares
 * Written into the bundle (__APP_VERSION__/__APP_BUILD__) and into dist/version.json.
 */
function git(cmd: string): string {
  try {
    return execSync(`git ${cmd}`, { stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim()
  } catch {
    return ''
  }
}

export function appVersionInfo() {
  const count = git('rev-list --count HEAD') || '0'
  const build = git('rev-parse --short HEAD') || String(Date.now())
  const date = git('log -1 --format=%cI') || new Date().toISOString()
  return { version: `1.0.${count}`, build, date }
}

export function appVersionPlugin(): Plugin {
  const info = appVersionInfo()
  return {
    name: 'heidari-app-version',
    config: () => ({
      define: {
        __APP_VERSION__: JSON.stringify(info.version),
        __APP_BUILD__: JSON.stringify(info.build),
        __APP_DATE__: JSON.stringify(info.date),
      },
    }),
    generateBundle() {
      this.emitFile({ type: 'asset', fileName: 'version.json', source: JSON.stringify(info) })
    },
  }
}
