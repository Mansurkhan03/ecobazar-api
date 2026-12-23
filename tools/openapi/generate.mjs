import { readFile, writeFile, mkdir } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import openapiTS, { astToString } from "openapi-typescript";

const spec = new URL("../../docs/responses.yml", import.meta.url);
const targets = ["app", "admin"];
const args = process.argv.slice(2);
const check = args.includes("--check");
const clients = args.filter((arg) => arg !== "--check");
const output =
    "// Generated from api/docs/responses.yml. Run npm run api:generate.\n" +
    astToString(await openapiTS(spec));

for (const client of clients.length ? clients : targets) {
    if (!targets.includes(client)) throw new Error("Unknown client: " + client);
    const dir = new URL(`../../../${client}/generated/`, import.meta.url);
    const file = new URL("shop.d.ts", dir);
    if (check) {
        if ((await readFile(file, "utf8")) !== output) {
            console.error(
                `${client}: stale OpenAPI declarations. Run npm run api:generate.`,
            );
            process.exitCode = 1;
        }
    } else {
        await mkdir(dir, { recursive: true });
        await writeFile(file, output);
        console.log(fileURLToPath(file));
    }
}
