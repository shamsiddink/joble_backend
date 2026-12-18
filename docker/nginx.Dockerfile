# Образ nginx для прода: на сервере нет исходников, поэтому public/ и конфиг запечены в образ.
# Локально nginx по-прежнему монтирует ./public и docker/nginx.conf (docker-compose.yml).
FROM nginx:1.27-alpine

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
# Та же ссылка, что делает `php artisan storage:link` в контейнере app: загруженные логотипы и файлы
# лежат в общем томе storage, который монтируется и сюда
RUN rm -rf /var/www/html/public/storage \
    && ln -s /var/www/html/storage/app/public /var/www/html/public/storage
