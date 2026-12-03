# EC2 deployment checklist
- Use a supported Linux AMI; install Docker Engine and Compose or configure LAMP.
- Use IAM role for S3 integration; scope access to the image prefix. No embedded AWS keys.
- Security group: HTTPS 443 from intended clients, SSH 22 only from a trusted admin IP (or use SSM). Do not expose MySQL 3306.
- Clone private repo through authorized Git credentials. Create .env locally with restricted permissions and unique credentials.
- Start compose. Application binds to loopback port 8080 by default; configure a TLS reverse proxy to it. Ensure HTTPS is correctly communicated to PHP, or configure session.cookie_secure=1 at the production PHP layer.
- Create initial admin and staff, verify login, permissions and sample stock movements.
- Configure rate limits for login, security patching, encrypted backups, monitoring, database recovery and HTTPS before public use.
- Run tests/TEST_PLAN.md and save screenshots plus actual results for presentation.
- Do not claim live deployment until it has actually been deployed and checked.
