# Configuration

## Environment Variables

You can configure the Vite integration using environment variables. This is useful for setting different configurations for development, testing, and production environments.


**VITE_SERVER_URL**: Sets the URL to the Vite HMR development server.
  ```
  VITE_SERVER_URL=http://127.0.0.1:5173
  ```

**VITE_SERVER_CHECK_URL**: Sets the URL to check if the Vite development server is running.  Defaults to `VITE_SERVER_URL` if not set.
  ```
  VITE_SERVER_CHECK_URL=http://host.docker.internal:5173
  ```

## Multiple Vite Instances

If you have multiple Vite builds/dev servers (e.g. multiple themes), configure named instances via `Somar\Vite\ViteRegistry`.

```yml
Somar\Vite\ViteRegistry:
  default: app
  dev_client_mode: one
  instances:
    app:
      build_path: 'themes/app/dist'
      manifest_path: '.vite/manifest.json'
      dev_server_url_env: 'VITE_APP_SERVER_URL'
      dev_server_check_url_env: 'VITE_APP_SERVER_CHECK_URL'
    theme2:
      build_path: 'themes/theme2/dist'
      manifest_path: '.vite/manifest.json'
      dev_server_url_env: 'VITE_THEME2_SERVER_URL'
      dev_server_check_url_env: 'VITE_THEME2_SERVER_CHECK_URL'
```

If an instance has its own dev server URL but no check URL, its dev server URL is used for the check.

`dev_client_mode`:
- `one` (recommended): only inject `@vite/client` once per request (the first instance used wins)
- `all`: inject `@vite/client` for every instance used


## Manifest Provider

**build_path**: This is the path to the directory where the Vite build artifacts are stored. It must be set in the `ManifestProvider` configuration. Example:
  ```php
  ManifestProvider::config()->set('build_path', 'path/to/build');
  ```
  or
  ```yml
  Somar\Vite\ManifestProvider:
    build_path: 'path/to/build'
  ```
**manifest_path**: This is the path to the manifest file relative to the build path. It defaults to `.vite/manifest.json` but can be customized in the `ManifestProvider` configuration. Example:
  ```php
  ManifestProvider::config()->set('manifest_path', 'custom_manifest.json');
  ```  
  or
  ```yml
  Somar\Vite\ManifestProvider:
    manifest_path: 'custom_manifest.json'
  ```
