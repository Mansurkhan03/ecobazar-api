import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import Ajv from "ajv/dist/2020.js";
import { parse } from "yaml";

const [document, samples] = JSON.parse(readFileSync(0, "utf8"));
const spec = parse(
    readFileSync(new URL("../../docs/responses.yml", import.meta.url), "utf8"),
);
const ajv = new Ajv({ strictSchema: false });
const checks = new Map();
for (const [name, schema] of Object.entries(spec.components.schemas)) {
    assert.deepEqual(document.components.schemas[name], schema, name);
}
for (const [path, operations] of Object.entries(spec.paths)) {
    for (const [method, operation] of Object.entries(operations)) {
        if (method === "parameters") continue;
        for (const [status, response] of Object.entries(operation.responses)) {
            const key = [path, method, status].join(" ");
            const schema =
                document.paths["/api" + path][method].responses[status].content[
                    "application/json"
                ].schema;
            assert.deepEqual(
                schema,
                response.content["application/json"].schema,
                key,
            );
            checks.set(
                key,
                ajv.compile({ components: spec.components, ...schema }),
            );
        }
    }
}
const revision = ajv.compile({
    components: spec.components,
    $ref: "#/components/schemas/QuoteRevision",
});
const seen = new Set();
let count = 0;
for (const [path, method, status, body] of samples) {
    const key = [path, method, status].join(" ");
    const validate = checks.get(key);
    if (!validate) continue;
    if (key === "/orders post 409" && body?.code === "PRICE_CHANGED") {
        assert(
            revision(body),
            "Invalid quote revision: " + ajv.errorsText(revision.errors),
        );
    }
    assert(validate(body), key + ": " + ajv.errorsText(validate.errors));
    seen.add(key);
    count++;
}
for (const key of [
    "/checkout/quote post 200",
    "/orders post 200",
    "/orders get 200",
    "/orders/{id} get 200",
    "/orders/{id}/reorder get 200",
    "/orders/{id}/reorder post 200",
    "/orders/{id}/reorder post 409",
    "/orders get 422",
    "/products get 200",
    "/admin/orders/{id} get 200",
    "/admin/products post 201",
    "/admin/catalog/import post 200",
    "/admin/catalog/import post 409",
    "/admin/catalog/export get 200",
    "/admin/alerts get 200",
    "/admin/alerts patch 200",
]) {
    assert(seen.has(key), "Missing API sample: " + key);
}
// Keep required nullable properties distinct from omitted fields.
const quote = samples.find(
    ([path, , status]) => path === "/checkout/quote" && status === 200,
)[3];
const validQuote = checks.get("/checkout/quote post 200");
assert(validQuote({ ...quote, id: null, delivery: "", deliveryZoneId: null }));
const missing = { ...quote };
delete missing.id;
assert(!validQuote(missing));
assert(!validQuote({ ...quote, total: String(quote.total) }));
console.log(
    `Verified OpenAPI export and ${count} responses across ${seen.size} route/status combinations.`,
);
