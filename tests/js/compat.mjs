// Reads scenarios as JSON on stdin, runs them with lunr.js and prints the
// results as JSON. Used by tests/JsCompatTest.php.
import lunr from "lunr";

lunr.utils.warn = () => {};

process.stdin.setEncoding("utf8");
const input = JSON.parse(await new Promise((resolve) => {
  let data = "";
  process.stdin.on("data", (c) => (data += c));
  process.stdin.on("end", () => resolve(data));
}));

function runQueries(idx, queries) {
  return queries.map((q) => {
    try {
      const results = typeof q === "string"
        ? idx.search(q)
        : idx.query((query) => q.forEach((clause) => query.term(clause.term, clause.options)));
      return { results: results.map((r) => ({ ref: r.ref, score: r.score, matchData: r.matchData })) };
    } catch (e) {
      if (e instanceof lunr.QueryParseError) {
        return { error: { message: e.message, start: e.start, end: e.end } };
      }
      return { error: { message: String(e && e.message), other: true } };
    }
  });
}

const output = input.map((scenario) => {
  if (scenario.load) {
    const idx = lunr.Index.load(JSON.parse(scenario.load));
    return { roundtrip: JSON.stringify(idx), queries: runQueries(idx, scenario.queries) };
  }
  const idx = lunr(function () {
    if (scenario.ref) this.ref(scenario.ref);
    for (const f of scenario.fields) {
      const attrs = {};
      if (f.boost !== undefined) attrs.boost = f.boost;
      if (f.from) attrs.extractor = (doc) => doc[f.from];
      this.field(f.name, attrs);
    }
    if (scenario.b !== undefined) this.b(scenario.b);
    if (scenario.k1 !== undefined) this.k1(scenario.k1);
    this.metadataWhitelist = scenario.whitelist || [];
    for (const d of scenario.docs) this.add(d.doc, d.boost === undefined ? undefined : { boost: d.boost });
  });
  return { index: JSON.stringify(idx), queries: runQueries(idx, scenario.queries) };
});

process.stdout.write(JSON.stringify(output));
