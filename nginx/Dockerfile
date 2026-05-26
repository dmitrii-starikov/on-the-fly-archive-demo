FROM debian:bookworm-slim AS builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential git curl ca-certificates \
    libpcre3-dev zlib1g-dev libssl-dev libxml2-dev \
    libxslt1-dev libgd-dev libgeoip-dev \
 && rm -rf /var/lib/apt/lists/*

# mod_zip with the commit what supports CRC32-less
ARG MOD_ZIP_COMMIT=a9f9afa441117831cc712a832c98408b3f0416f6
RUN git clone https://github.com/evanmiller/mod_zip.git /tmp/mod_zip \
 && cd /tmp/mod_zip \
 && git checkout ${MOD_ZIP_COMMIT}

ARG NGINX_VERSION=1.24.0
RUN curl -sSL "http://nginx.org/download/nginx-${NGINX_VERSION}.tar.gz" \
      | tar -xz -C /tmp \
 && cd /tmp/nginx-${NGINX_VERSION} \
 && ./configure \
      --prefix=/etc/nginx \
      --sbin-path=/usr/sbin/nginx \
      --modules-path=/usr/lib/nginx/modules \
      --conf-path=/etc/nginx/nginx.conf \
      --error-log-path=/var/log/nginx/error.log \
      --http-log-path=/var/log/nginx/access.log \
      --pid-path=/var/run/nginx.pid \
      --with-compat \
      --with-http_ssl_module \
      --with-http_v2_module \
      --with-http_gzip_static_module \
      --add-dynamic-module=/tmp/mod_zip \
 && make -j"$(nproc)" \
 && make install

FROM debian:bookworm-slim

COPY --from=builder /usr/sbin/nginx /usr/sbin/nginx
COPY --from=builder /etc/nginx /etc/nginx
COPY --from=builder /usr/lib/nginx /usr/lib/nginx

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpcre3 zlib1g libssl3 libxml2 \
 && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /var/log/nginx /var/cache/nginx /var/run

COPY nginx.conf /etc/nginx/nginx.conf

EXPOSE 80

CMD ["nginx", "-g", "daemon off;"]
