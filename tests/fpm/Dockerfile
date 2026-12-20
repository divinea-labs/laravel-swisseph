# PHP-FPM + nginx image for tests/fpm/run.sh: libswe.so is built inside the image with
# native/build.sh (glibc of the image). The package, its vendor/ and the ephemeris files are
# mounted at run time, so only a change to this file or to native/build.sh rebuilds the image.
FROM php:8.4-fpm

RUN apt-get update \
 && apt-get install -y --no-install-recommends nginx git make gcc libc6-dev libffi-dev curl ca-certificates apache2-utils \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install ffi opcache

COPY --from=native build.sh /opt/native/build.sh
RUN bash /opt/native/build.sh /opt/swe && rm -f /opt/swe/swetest

COPY nginx.conf /etc/nginx/nginx.conf
COPY start.sh /usr/local/bin/swe-start
