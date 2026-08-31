# Development image for the Next.js app (apps/web).
#
# Runs `next dev` -- fine for local development where docker-compose bind
# mounts the source over this and node_modules is a named volume (see
# docker-compose.yml). A production image (multi-stage `next build` +
# `next start`, or standalone output) is a Phase 13 task -- see
# docs/deployment.md.
FROM node:22-alpine

WORKDIR /app

# node:22-alpine ships an npm (10.x) too old to read a package-lock.json
# written by the npm that generated it (11.x) -- pin to match rather than
# hitting a cryptic "Invalid Version" error from `npm ci`.
RUN npm install -g npm@11.14.1

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

EXPOSE 3000

CMD ["npm", "run", "dev"]
