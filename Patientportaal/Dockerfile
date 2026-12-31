# Multi-stage build: Node build → nginx non-root + lichte auth-proxy.
# Geen .env of node_modules in de runtime-image.
# CRM_API_KEY / CRM_UPSTREAM worden bij container-start geïnjecteerd (nooit in de JS-bundle).

FROM node:22-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
# Productie weigert mock-auth; forceer keycloak-stand in de image.
ENV VITE_AUTH_MODE=keycloak
ARG VITE_KEYCLOAK_URL=
ARG VITE_CRM_API_URL=
ARG VITE_KEYCLOAK_REALM=crm
ARG VITE_KEYCLOAK_CLIENT_ID=patient-portal
ENV VITE_KEYCLOAK_URL=$VITE_KEYCLOAK_URL
# Browser praat same-origin met de portalproxy; CRM-host blijft server-side.
ENV VITE_CRM_API_URL=same-origin
ENV VITE_KEYCLOAK_REALM=$VITE_KEYCLOAK_REALM
ENV VITE_KEYCLOAK_CLIENT_ID=$VITE_KEYCLOAK_CLIENT_ID
RUN npm run build:docker \
  && node -e "\
const {URL}=require('url');\
const origins=new Set();\
for (const v of [process.env.VITE_KEYCLOAK_URL]) {\
  if (!v) continue;\
  try { origins.add(new URL(v).origin); } catch {}\
}\
origins.add('https://nominatim.openstreetmap.org');\
process.stdout.write([...origins].join(' '));\
" > /tmp/csp-connect-src.txt

FROM nginxinc/nginx-unprivileged:1.27-alpine
USER root
RUN apk add --no-cache nodejs
COPY nginx.conf.template /etc/nginx/templates/default.conf.template
COPY docker-entrypoint.sh /docker-entrypoint.sh
COPY server /app/server
COPY --from=build /tmp/csp-connect-src.txt /tmp/csp-connect-src.txt
COPY --from=build /app/live-zetten /usr/share/nginx/html
RUN chmod +x /docker-entrypoint.sh \
  && mkdir -p /app/server/.data \
  && chown -R 101:101 /etc/nginx/templates /tmp/csp-connect-src.txt /docker-entrypoint.sh /app
USER 101
ENV CRM_UPSTREAM=
ENV CRM_API_KEY=
ENV VITE_KEYCLOAK_URL=
ENV VITE_KEYCLOAK_REALM=crm
ENV VITE_KEYCLOAK_CLIENT_ID=patient-portal
ENV AUTH_SESSIE_PORT=8081
ENV AUTH_SESSIE_HOST=127.0.0.1
ENV NODE_ENV=production
ENV FORCE_SECURE_COOKIE=1
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s \
  CMD wget -qO- http://127.0.0.1:8080/healthz || exit 1
ENTRYPOINT ["/docker-entrypoint.sh"]
