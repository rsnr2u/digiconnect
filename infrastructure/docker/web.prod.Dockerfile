# Production image for the Next.js app (apps/web) -- Phase 13 production
# hardening. `web.Dockerfile` (dev) runs `next dev`; this runs a real
# built artifact (`next build` with `output: "standalone"` +
# `node server.js`), the gap docs/deployment.md flagged since Phase 1.
#
# Multi-stage: the build stage has the full toolchain (npm, devDependencies,
# source); the runtime stage copies only what `output: "standalone"`
# actually traces as needed to run, so the shipped image doesn't carry
# devDependencies, the rest of node_modules, or build tooling.

FROM node:22-alpine AS build

WORKDIR /app

# node:22-alpine ships an npm (10.x) too old to read a package-lock.json
# written by the npm that generated it (11.x) -- pin to match, same
# reasoning as web.Dockerfile.
RUN npm install -g npm@11.14.1

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
# NEXT_PUBLIC_* values are baked into the client bundle at build time,
# not read from the runtime environment -- a real backend URL must be
# supplied as a build arg for a real deployment; the placeholder here
# only matters if this image is ever built without one.
ARG NEXT_PUBLIC_API_URL=http://localhost:8000/api/v1
ENV NEXT_PUBLIC_API_URL=${NEXT_PUBLIC_API_URL}
RUN npm run build

FROM node:22-alpine AS runtime

WORKDIR /app
ENV NODE_ENV=production
ENV HOSTNAME=0.0.0.0
ENV PORT=3000

# Standalone output's own server.js + its traced node_modules subset,
# plus the static assets and public folder it doesn't bundle itself.
COPY --from=build /app/.next/standalone ./
COPY --from=build /app/.next/static ./.next/static
COPY --from=build /app/public ./public

# Runs as an unprivileged user rather than root (node:22-alpine already
# defines this uid/gid) -- a real production hardening default, not
# optional here the way dev's UID-matching trick is.
USER node

EXPOSE 3000

CMD ["node", "server.js"]
