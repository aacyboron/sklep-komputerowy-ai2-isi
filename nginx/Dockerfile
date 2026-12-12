FROM node:24-alpine AS assets

WORKDIR /frontend

COPY ./frontend/package*.json ./
RUN npm ci

COPY ./frontend ./
RUN npm run build

FROM nginx:alpine

COPY ./nginx/nginx.conf /etc/nginx/nginx.conf
COPY ./backend/public /var/www/public
COPY --from=assets /backend/public/spa /var/www/public/spa

WORKDIR /var/www/public

EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
