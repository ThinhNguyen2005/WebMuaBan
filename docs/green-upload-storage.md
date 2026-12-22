# Green staging upload storage

## Root cause

The running app container had read-only bind mounts for the full `public` tree. Product submissions use `saveUploadedImage()` to create processed JPEGs under `public/uploads/products`, so image processing succeeded but writing the result failed. Directory mode bits could not override the read-only mount.

## Persistent app configuration

`docker-compose.green.yml` keeps `app`, `config`, `public`, and `tests` bind-mounted read-only, then mounts the existing host upload directories over the nested upload targets read-write. It pins a clean `webmuaban-green-clean:local` image built from the project Dockerfile and composer.lock, including Guzzle 7.19.1 and PSR-7 2.13.8. It sets `apache2-foreground` as the entrypoint, matching the live container and avoiding the Dockerfile entrypoint's recursive `chown` over host bind mounts.

## Launch

From the repository root, build the app image from the current Dockerfile and `composer.lock` when dependencies or source image contents change:

```powershell
docker --context kiri compose -p wmb_green -f docker-compose.staging.yml -f docker-compose.green.yml build app
```

Then apply only the app service:

```powershell
docker --context kiri compose -p wmb_green -f docker-compose.staging.yml -f docker-compose.green.yml up -d --no-deps --force-recreate app
```

Do not add `--volumes` and do not recreate the database service. The compose override writes upload files directly to the existing host directories under `public/uploads` and `public/assets/uploads`.

## Verification

After launch, confirm `wmb_green-app-1` is healthy; verify `/health.php`, `/`, and `/products` return 200; confirm `www-data` can write to `public/uploads/products` and `public/assets/uploads`; then write and remove uniquely named GD JPEG probes in `public/uploads/products`. Do not leave probes in the upload directory or create demo records.
