#!/usr/bin/env bun
/**
 * Bundler entry point — replaces the old Grunt pipeline.
 *
 * Modes:
 *   dev (default) — watcher, prettier on JS source change (no ZIP, no i18n)
 *   build         — both flavors: build:github + build:wporg (+ Plugin Check)
 *   build:wporg   — production build → release/wporg/{name}.zip
 *   build:github  — production build + .mo → release/github/{name}.zip
 *   make-pot      — translations only (.pot + .po update)
 *   test          — PHPUnit (tests/php/phpunit.xml)
 *
 * This plugin ships no CSS/JS of its own, so there are no asset pipelines.
 */

import { dirname, join, resolve } from "node:path";
import { existsSync, watch } from "node:fs";
import { executionTime, log } from "./consoleHelpers.mjs";
import { ProgressBar } from "./progressBar.mjs";
import { spawnAsync } from "./spawnAsync.mjs";
import { config } from "./config.mjs";
import { formatSources, cleanCompiled } from "./pipelines.mjs";
import { prettierFile } from "./tools.mjs";
import { makeZip } from "./makeZip.mjs";
import { makePot } from "./makePot.mjs";
import { pluginCheck } from "./pluginCheck.mjs";

const root = resolve(dirname(new URL(import.meta.url).pathname), "..");

/**
 * Friendly error printer — one-liners, no stack traces.
 *
 * @param {*} error Thrown error.
 */
function printError(error) {
  const message = error?.friendly
    ? error.message
    : error?.stack || String(error);
  log(message, "e");
}

/**
 * Production build for one flavor.
 *
 * @param {string} flavor "wporg" or "github".
 * @param {boolean} runTests Run PHPUnit before building (default true);
 *   the combined `build` mode runs it once for both flavors.
 */
async function build(flavor, runTests = true) {
  const start = Date.now();
  try {
    if (runTests) {
      await test();
    }
    const steps = flavor === "wporg" ? 5 : 4;
    const bar = new ProgressBar(steps);
    bar.tick("clean");
    await cleanCompiled();
    bar.tick("prettier");
    await formatSources();
    bar.tick("i18n");
    await makePot(flavor === "github");
    bar.tick("zip");
    await makeZip(flavor);
    bar.tick("done");
    log(
      `BUILD OK (${flavor}) in ${((Date.now() - start) / 1000).toFixed(2)}s`,
      "s",
    );
  } catch (error) {
    log("BUILD FAILED", "e");
    printError(error);
    process.exit(1);
  }
}

/**
 * Dev watcher — prettier on JS source change, no ZIP, no i18n.
 */
function dev() {
  const exitAfterMs = Bun.env.DEV_EXIT_AFTER_MS || "";
  if (exitAfterMs) {
    setTimeout(() => {
      log(`dev — exiting after ${exitAfterMs} ms (DEV_EXIT_AFTER_MS)`, "i");
      process.exit(0);
    }, Number(exitAfterMs));
  }
  log(
    "dev — watching for changes (no auto browser reload, refresh manually)",
    "i",
  );

  let timer = null;
  const queue = new Set();

  const processQueue = async () => {
    timer = null;
    const changed = [...queue];
    queue.clear();
    const js = changed.some(
      (f) => f.startsWith("assets/scripts/src/") && f.endsWith(".js"),
    );
    if (!js) {
      return;
    }
    try {
      for (const file of changed.filter(
        (f) => f.startsWith("assets/scripts/src/") && f.endsWith(".js"),
      )) {
        await prettierFile(join(root, file));
      }
      log(`dev — formatted (${changed.length} changed)`, "s");
    } catch (error) {
      printError(error);
    }
  };

  watch(root, { recursive: true }, (event, filename) => {
    if (!filename) {
      return;
    }
    const rel = filename.replace(/\\/g, "/");
    const relevant =
      rel.startsWith("assets/scripts/src/") && rel.endsWith(".js");
    if (!relevant) {
      return;
    }
    queue.add(rel);
    if (!timer) {
      timer = setTimeout(processQueue, 200);
    }
  });
}

/**
 * PHPUnit (grunt `test` parity, jshint dropped).
 *
 * @param {boolean} testdox Use the verbose --testdox report. Dots
 *                          (default PHPUnit output) in build pipelines,
 *                          testdox for `bun run test`.
 */
async function test(testdox = true) {
  if (!existsSync("vendor/bin/phpunit")) {
    log("PHPUnit not found — run `composer install` first.", "w");
    process.exit(1);
  }
  const args = ["--configuration", "tests/php/phpunit.xml", "--colors=always"];
  if (testdox) {
    args.push("--testdox");
  }
  const result = await spawnAsync("vendor/bin/phpunit", args, "PHPUnit", false);
  if (result.stdout.trim()) {
    console.log(result.stdout.trim());
  }
  if (result.code !== 0) {
    process.exit(result.code);
  }
}

/**
 * Update the vendored iWorks libraries (git submodules) — parity with the
 * ~/bin/update-iworks-libriares.sh script: git pull inside each submodule.
 */
async function updateLibraries() {
  const submodules = [
    { path: "includes/iworks/options", label: "iWorks Options" },
    { path: "includes/iworks/rate", label: "iWorks Rate" },
  ];
  let failed = false;
  for (const { path, label } of submodules) {
    if (!existsSync(join(root, path))) {
      log(`update-libs — ${path} not found, skipped`, "w");
      continue;
    }
    log(`update-libs — updating ${label} (${path})`, "i");
    const result = await spawnAsync("git", ["-C", path, "pull"], label, false);
    if (result.stdout.trim()) {
      console.log(result.stdout.trim());
    }
    if (result.stderr.trim()) {
      console.log(result.stderr.trim());
    }
    if (result.code !== 0) {
      failed = true;
    }
  }
  if (failed) {
    log("update-libs — one or more submodules failed to update", "e");
    process.exit(1);
  }
  log("update-libs — all iWorks libraries updated", "s");
}

// ─── Mode dispatch ────────────────────────────────────────────────────────────

const mode = process.argv[2] || "dev";

const modes = {
  dev: () => dev(),
  build: async () => {
    await test(false);
    await build("github", false);
    await build("wporg", false);
  },
  "build:wporg": () => build("wporg"),
  "build:github": () => build("github"),
  "make-pot": () => executionTime("make-pot", () => makePot(false)),
  test: () => test(),
  "plugin-check": async () => {
    await test();
    await pluginCheck(config.name, config.version);
  },
  "update-libs": () => updateLibraries(),
};

if (!modes[mode]) {
  log(
    `Unknown mode "${mode}". Available: ${Object.keys(modes).join(", ")}`,
    "e",
  );
  process.exit(1);
}

try {
  await modes[mode]();
} catch (error) {
  printError(error);
  process.exit(1);
}
