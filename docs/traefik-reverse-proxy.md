# Traefik Reverse Proxy

In production/staging, **Cafe Berco** runs on an internal application node and is exposed to the internet through **Traefik** on the gateway node over the VPN tunnel.

## Dynamic Configuration

A template is provided at `traefik/cafe-berco.yml.example`.

1. Copy the template into Traefik's dynamic configuration directory on your gateway node:

   ```bash
   cp traefik/cafe-berco.yml.example /path/to/traefik/config/dynamic/cafe-berco.yml
   ```

2. Update the placeholders in `cafe-berco.yml`:
   - Replace `staging.example.com` with your staging domain.
   - Replace `<NODE_VPN_IP>:<APP_PORT>` with the application node's VPN IP and `APP_PORT` (e.g., `http://10.x.x.x:8085`).

3. Ensure your DNS provider has an `A` record pointing the staging domain to your gateway node's public IP.

4. Traefik will automatically pick up the file and provision TLS certificates via `dns-resolver`.
