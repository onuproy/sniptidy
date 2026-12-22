# SnipTidy 0.1.0-beta.1: fix-list report

Branch: `claude/beta1-release-fixes`. Base: `codex/draft-isolation` plus the uncommitted 0.1.0-alpha.14.6.7 working copy (commit b96d521).
Made by Claude (Anthropic) while the main AI developer was unavailable. Every code change has a `SnipTidy beta.1` comment next to it.

Result: Plugin Check (with experimental checks) = 0 errors, 0 warnings. Tests: 37 of 37 files pass (2 new test files: security-beta1, perf-beta1).

Commits:
- b96d521 snapshot of local 14.6.7 work (no changes by Claude)
- 9628c73 group A, WordPress.org compliance
- e759a2d group B, security
- 4d7064e group C, performance
- 5578f25 + next commit, group D and E, admin UI, wording, cleanup

## Group A. WordPress.org
| Item | Status | Note |
|---|---|---|
| A1 readme.txt | DONE | Stable tag 0.1.0-beta.1 = Version header |
| A2 uninstall.php | DONE | 7 tables, all options, transients, 2 cron hooks, multisite |
| A3 late escaping | DONE | Already fixed in 14.6.7, verified by Plugin Check |
| A4 translators comments | DONE | Already fixed in 14.6.7, verified |
| A5 SQL prepare | DONE | 14.6.7 + Storage::read now passes explicit args |
| A6 ABSPATH guard | DONE | Every file in src/ |
| A7 sanitize superglobals | DONE | Runtime::method() for REQUEST_METHOD |
| A8 readable source | DONE | package.json + build.js, readme FAQ explains build |
| A9 header + SNIPTIDY_VERSION | DONE | One constant, used everywhere |
| A10 dead code | PARTIAL | Domain/Snippet.php moved to tests/. SNIPTIDY_TESTING kept because 37 test files need it; tests/ is excluded from the zip by .distignore |
| A11 PhpOutput comment | DONE | |

## Group B. Security
| Item | Status | Note |
|---|---|---|
| B1 SEC-01 entity bypass | DONE | Decoded + raw value both checked; url/expression/image-set/@import |
| B2 SEC-02 attribute selector leak | DONE | url() is rejected in rules with attribute value selectors |
| B3 SEC-05 data-* gadgets | DONE | data-wp-*, bind, on, ng-, v-, x-, hx-, alpine, turbo, bs-content/template |
| B4 SEC-06 edit_css | DONE | |
| B5 SEC-07 shortcode in REST | DONE | No output in REST requests |
| B6 SEC-09 wording | DONE | |
| B7 SEC-10 reactivation notice | DONE | Plugins screen notice with resume link |
| B8 SEC-11 visitor writes | DONE | One recovery write per revision per request |
| B9 capability in Controls::change | DONE | |

## Group C. Performance
| Item | Status | Note |
|---|---|---|
| C1 PERF-01 skip re-validation | DONE | validator_version stamp + one-time backfill |
| C2 PERF-02 output cache | DONE | HTML and text output, object cache or transient |
| C3 PERF-03 no JOIN per request | DEFERRED | Needs schema v2. Bumping the schema pauses all front-end output until an admin visits, too risky for beta.1 |
| C4 PERF-04 shortcode memo | DEFERRED | Tried, broke 3 test files, reverted |
| C5 PERF-05 end buffer early | DONE | |
| C6 PERF-06 cleanup cron | DONE | Autosaves 7 days, events 180 days |
| C7 PERF-08 events index | DEFERRED | Needs schema v2 (same reason as C3) |
| C8 PERF-09/10 library list | DEFERRED | Library is paged; measure before changing |
| C9 PERF-11 duplicate lint | DEFERRED | Low impact |
| C10 PERF-12 combine style tags | DEFERRED | Changes output order, risk for existing sites |
| C11 snipTidyRun rename | DONE | IIFE wrap not done (no gain, global names already unique) |

## Group D. QA and UI
| Item | Status | Note |
|---|---|---|
| D1 M-1 resumed notice | DONE | |
| D2 M-2 dashboard notice | DONE | Hideable Dashboard widget (id sniptidy-safe-mode kept), notice only while paused |
| D3 M-3 messages | DONE | Hooks/closures, if/loops, blocked functions, let/var, HTML in JS, empty CSS value, unclosed HTML tags |
| D4 M-4 mobile order | DONE | Versions panel last and folded at 960 px or less |
| D5 L-1 Site Head | DONE | |
| D6 L-2 history | DONE | Labels, "Versions", no Restore on current draft |
| D7 L-3 restore dialog | DONE | |
| D8 L-4 paused state | DONE | |
| D9 L-5 language switch note | DONE | |
| D10 L-6 dirty tracking | DONE | |
| D11 L-7 show all lint errors | DONE | Already lists every CSS/JS/HTML issue (up to 200); covered by qa165 test |
| D12 L-8 schedule dates | DONE | Warnings. Compare still shows raw values |
| D13 L-9 Compare | DONE | |
| D14 L-10 Cmd on Mac | DONE | |
| D15 L-11 PHP wording | DONE | |
| D16 L-12 error box | DONE | |
| D17 L-13 settings | DONE | Grouped fields with help text. Checkbox kept (radio would change saved option) |
| D18 L-14 copy | DONE | |
| D19 block theme hooks | DONE | |
| D20 i18n | PARTIAL | All new and touched PHP strings use __(). JS strings are still English literals, so wp_set_script_translations is not useful yet |

## Group E. Cleanup
| Item | Status | Note |
|---|---|---|
| E1 phpcbf | SKIPPED | A full reformat touches every line and would conflict with the main developer's next work. Plugin Check is already clean |
| E2 LF + .gitattributes | DONE | |
| E3 wp_json_encode cache key | DONE | |
| E4 justified phpcs:ignore | DONE | |
| E5 enqueue in admin_enqueue_scripts | DEFERRED | Current enqueue works (footer). Low value |

## Not changed on purpose
- No new features. No change to saved data format or schema version.
- Live site onuproy.dev was not touched.
