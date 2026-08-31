import path from "node:path";
import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // This app isn't a standalone git repo -- it lives under the digiconnect/
  // monorepo root (see docs/development.md) -- so tell Turbopack explicitly
  // where the workspace root is instead of letting it guess from a parent
  // package-lock.json outside this git repo.
  turbopack: {
    root: path.join(__dirname),
  },
  // Phase 13 production hardening (docs/deployment.md): the standalone
  // output traces only the node_modules a production `node server.js`
  // actually needs, so the production image can copy that instead of
  // the full node_modules tree -- doesn't affect `next dev`.
  output: "standalone",
};

export default nextConfig;
