// scripts/design-scan.mjs
import fs from "fs";
import path from "path";
import { execSync } from "child_process";

const SRC = process.env.SRC || "src";
const TOK = process.env.TOK || "tokens";
const SCAN_ALL = process.env.SCAN_ALL === "1";
const UI_EXT = /\.(css|scss|tsx|jsx|ts|js|vue|svelte|html|astro)$/i;
const IGNORE = /(?:^|[\\/])(node_modules|\.next|dist|build|\.git)(?:[\\/]|$)/;

function walk(dir, out = []) {
  if (!fs.existsSync(dir)) return out;
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (IGNORE.test(p)) continue;
    if (e.isDirectory()) walk(p, out);
    else if (UI_EXT.test(p)) out.push(p);
  }
  return out;
}

let files = process.argv.slice(2).filter((f) => fs.existsSync(f));
let scope = "explicit";
if (!files.length) {
  if (!SCAN_ALL) {
    try {
      const a = execSync("git diff --name-only HEAD", { encoding: "utf8", stdio: ["ignore", "pipe", "ignore"] });
      const b = execSync("git ls-files --others --exclude-standard", { encoding: "utf8", stdio: ["ignore", "pipe", "ignore"] });
      files = [...new Set(`${a}\n${b}`.split(/\r?\n/).filter(Boolean))].filter((f) => UI_EXT.test(f) && !IGNORE.test(f) && fs.existsSync(f));
      scope = "git changed";
    } catch {}
  }
  if (!files.length) { files = walk(SRC); scope = `all of ${SRC}`; }
}
if (!files.length) { console.log("SCAN: 0 UI files found"); process.exit(0); }

// Off-grid spacing (review): arbitrary px values that are not multiples of 4 (2px nudges allowed), and x.5 Tailwind steps.
const off = (n) => n % 4 !== 0 && n !== 2;
const offGrid = (l) =>
  [...l.matchAll(/(?<!\w)(?:[mp][trblxyse]?|gap(?:-[xy])?|space-[xy]|inset(?:-[xy])?|top|right|bottom|left|size|(?:min-|max-)?h)-\[(\d+(?:\.\d+)?)px\]/g)].some((m) => off(+m[1])) ||
  [...l.matchAll(/(?<![\w-])(?:padding|margin|gap|row-gap|column-gap|top|right|bottom|left)(?:-(?:top|right|bottom|left|inline|block))?:\s*(\d+(?:\.\d+)?)px/g)].some((m) => off(+m[1])) ||
  /(?<!\w)(?:[mp][trblxyse]?|gap(?:-[xy])?|space-[xy])-[1-9]\d*\.5\b/.test(l);

// Allow mask-image gradients on the same line or directly following a "mask-image:" line.
const allowMaskImage = (line, i, lines) =>
  /mask-image/i.test(line) || (i > 0 && /mask-image\s*:\s*$/i.test(lines[i - 1]));

const checks = [
  ["colors", /(?<!href=["'])#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b|\b(?:rgba?|hsla?|oklch)\(/i, true],
  ["palette", /\b(?:bg|text|border|from|via|to|ring|fill|stroke|shadow|divide|outline|accent|caret|decoration|placeholder)-(?:(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-(?:50|[1-9]00|950)|white|black)\b/],
  ["brand-alpha", /\b(?:bg|text|border|ring|fill|stroke|shadow|outline)-(?:brand|primary|accent)[a-z-]*\/\d+|rgba\(\s*var\(--(?:brand|primary|accent)|--brand-rgb|color-mix\(/i],
  ["gradients", /linear-gradient|radial-gradient|conic-gradient|bg-gradient-to-|bg-linear-to-|bg-clip-text|text-transparent|\b(?:from|via|to)-(?:brand|primary|accent|transparent|black|white|slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|\[)|\bblur-(?:2xl|3xl)\b|blur\(\s*[4-9]\dpx|\b(?:aurora|mesh|orb)\b/i, false, false, allowMaskImage],
  ["pills", /class(?:Name)?\s*=\s*[^>]*?(?:\b(?:badge|chip|pill|eyebrow|kicker|overline)\b|(?<![-\w])tag(?![-\w]))|(?:^|[\s,>+~])\.(?:(?:badge|chip|pill|eyebrow|kicker|overline)\b|tag(?![-\w]))/i],
  ["badge-copy", />\s*(?:NEW|BETA|POPULAR|MOST POPULAR|COMING SOON|AI-POWERED|FEATURED)\s*</i],
  ["uppercase", /\buppercase\b|text-transform:\s*uppercase|small-caps|\btracking-(?:wide|wider|widest)\b|letter-spacing:\s*(?:0?\.(?:0[5-9]|[1-9])\d*(?:em|rem)|[1-9]\d*(?:\.\d+)?px)/i],
  ["side-stripe", /\bborder-(?:l|r|s|e)-(?:[2-9]|\[)|border-(?:left|right|inline-start|inline-end):\s*[2-9]px/i],
  ["glass", /backdrop-blur|backdrop-filter/i],
  ["motion", /hover:scale-(?:10[5-9]|1[1-9]\d)|animate-(?:bounce|ping)|\b(?:spring|wiggle)\b|transition-all|transition:\s*all|transition-\[?(?:width|height|padding|margin)|transition:\s*(?:width|height|padding|margin)/i],
  ["native", /<select\b|type=["'](?:checkbox|radio|date|time|range|color)["']|<(?:div|span)[^>]*onClick/i],
  ["fake-copy", /\b(?:lorem|ipsum|john doe|jane doe|acme|trusted by|seamless(?:ly)?|game-changing|cutting-edge|next-gen|empower|revolutioni[sz]e|supercharge|unlock the power|ai-powered)\b/i],
  ["vh", /\b(?:100vh|h-screen|min-h-screen)\b/],
  ["emoji", /(?![©®™↔-↙↩↪])\p{Extended_Pictographic}/u],
  ["shapes", /\brounded-full\b|rounded-\[\d{3,}|border-radius:\s*\d{3,}px|\btext-(?:xs|\[1[0-3]px\])[^"'\n]*\bpx-[1-3](?:\.5)?\b|\bpx-[1-3](?:\.5)?\b[^"'\n]*\btext-(?:xs|\[1[0-3]px\])\b/, false, true],
  ["card-grids", /\bgrid-cols-[3-9]\b|repeat\(\s*(?:[3-9]|auto-fit|auto-fill)|\bcolumns-[3-9]\b/, false, true],
  ["heavy-type", /\bfont-(?:bold|extrabold|black)\b|font-weight:\s*(?:[7-9]00|bold|bolder)\b/i, false, true],
  ["off-grid", offGrid, false, true],
  ["copy-tells", /\bwelcome back\b|>\s*[^<>{}=]*\w!\s*(?:<|$)/i, false, true]
];

let hardFails = 0;
const hardOut = [], revOut = [];
for (const [name, rx, skipTok, isReview, allow] of checks) {
  const hits = [];
  const test = typeof rx === "function" ? rx : (l) => rx.test(l);
  const allowed = typeof allow === "function" ? allow : allow ? (l) => allow.test(l) : null;
  for (const f of files) {
    if ((skipTok && f.includes(TOK)) || f.endsWith("design-scan.mjs")) continue;
    const lines = fs.readFileSync(f, "utf8").split(/\r?\n/);
    lines.forEach((line, i) => {
      if (test(line) && !(allowed && allowed(line, i, lines))) hits.push(`${f}:${i + 1} | ${line.trim().slice(0, 120)}`);
    });
  }
  (isReview ? revOut : hardOut).push(`${name}=${hits.length}`);
  if (!isReview) hardFails += hits.length;
  if (hits.length) {
    console.log(`\n[${isReview ? "REVIEW" : "FAIL"}] ${name} (${hits.length})`);
    hits.slice(0, 6).forEach((h) => console.log("  " + h));
  }
}
console.log(`\nPROOF 1: scan on ${files.length} files (${scope}): ${hardOut.join(" ")} | ${revOut.join(" ")}`);
process.exit(hardFails > 0 ? 1 : 0);
