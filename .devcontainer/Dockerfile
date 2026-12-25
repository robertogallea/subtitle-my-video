# The same system the production script targets.
FROM mcr.microsoft.com/devcontainers/base:ubuntu-24.04

RUN apt-get update \
    && apt-get install -y --no-install-recommends composer ffmpeg unzip \
        php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-xml php8.3-curl \
    && rm -rf /var/lib/apt/lists/*
