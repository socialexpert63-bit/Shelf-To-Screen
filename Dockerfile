FROM php:8.3-cli
WORKDIR /app
COPY . /app
RUN mkdir -p /app/data && chmod 775 /app/data
ENV PORT=8000
EXPOSE 8000
CMD ["sh", "-c", "php -S 0.0.0.0:${PORT} router.php"]
