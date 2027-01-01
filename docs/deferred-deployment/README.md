# Deferred deployment workflows

These two workflow definitions are preserved byte-for-byte as references, outside GitHub Actions' executable workflow directory. Project development is currently limited to local/CI quality work; neither staging nor production deployment is authorized or required. Reactivation needs a separate deployment decision, reviewed validation and user approval. The existing Terraform and deployment artifacts have not been applied or provisioned.

## Comprobación de la retención de fotografías

La regla de originales se limita al prefijo `private/originals/`. S3 programa
la caducidad de la versión actual a los tres días y de las versiones anteriores
un día después de pasar a no actuales. La ejecución es asíncrona. CloudFront
solo puede leer el prefijo `public/` y la política de KMS limita su permiso de
descifrado a la distribución configurada.

La prueba del módulo `infra/terraform/modules/s3-cloudfront` se ejecuta con
`terraform init -backend=false` y `terraform test`. Usa un proveedor simulado
y comprueba los permisos y la política de caducidad sin credenciales de AWS.

Cuando se autorice un entorno de validación en AWS, usar objetos sintéticos
bajo ambos prefijos. Confirmar que CloudFront solo entrega los públicos y
comprobar la caducidad efectiva de los originales y de sus versiones con
`ListObjectVersions` o el inventario de S3. Registrar las horas de creación y
eliminación porque la caducidad no equivale a un plazo estricto de 72 horas.
