# syntax=docker/dockerfile:1
# Image nginx PRISM: build React (Vite) lalu disajikan Nginx, yang juga meneruskan
# /api & /sanctum ke php-fpm. Build dari root repo: docker compose build nginx

FROM node:22-alpine AS build
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

FROM nginx:1.28-alpine
# Hanya variabel berawalan PRISM_ yang diganti di template (variabel Nginx seperti $host aman)
ENV NGINX_ENVSUBST_FILTER=PRISM_ \
    PRISM_HTTPS_REDIRECT_PORT=""
RUN rm /etc/nginx/conf.d/default.conf
COPY deploy/nginx/prism.conf.template /etc/nginx/templates/prism.conf.template
COPY deploy/nginx/maintenance.html /usr/share/nginx/maintenance/maintenance.html
COPY --from=build /app/dist /usr/share/nginx/html
