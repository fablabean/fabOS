#!/bin/sh
# Compila el firmware de las pantallas y deja en public/firmware/pantalla/ lo que
# graba la página «Instalar» del panel. Desde la raíz del proyecto:
#
#   docker run --rm -v "$PWD:/repo" -v fabos-arduino:/root/.arduino15 debian:bookworm-slim sh /repo/herramientas/pantalla-epaper/compilar.sh
#
# La primera vez descarga varios GB (el compilador del ESP32).
set -eu

export ARDUINO_LIBRARY_ENABLE_UNSAFE_INSTALL=false
ESP32=https://raw.githubusercontent.com/espressif/arduino-esp32/gh-pages/package_esp32_index.json
# Placa: CrowPanel 4,2" (ESP32-S3-WROOM-1-N8R8, USB por un CH340, por eso CDC apagado).
PLACA=esp32:esp32:esp32s3:CDCOnBoot=default,FlashSize=8M,PartitionScheme=default_8MB,PSRAM=opi

apt-get update -qq
apt-get install -y -qq curl ca-certificates python3 >/dev/null
curl -fsSL https://raw.githubusercontent.com/arduino/arduino-cli/master/install.sh | BINDIR=/usr/local/bin sh >/dev/null

arduino-cli core update-index --additional-urls "$ESP32"
arduino-cli core install esp32:esp32 --additional-urls "$ESP32"
arduino-cli lib install "Adafruit GFX Library"

arduino-cli compile --fqbn "$PLACA" --output-dir /tmp/salida /repo/herramientas/pantalla-epaper/firmware/epaper_receptor

# Sin esto una actualización mala no volvería atrás: nuestra verifyRollbackLater
# tiene que haber reemplazado («T», no «W») a la del núcleo.
nm=$(find /root/.arduino15/packages/esp32/tools -name 'xtensa*-elf-nm' | head -1)
"$nm" /tmp/salida/epaper_receptor.ino.elf | grep -q ' T verifyRollbackLater$' ||
  { echo "ERROR: la vuelta atrás de las actualizaciones no quedó enlazada" >&2; exit 1; }
echo "Vuelta atrás de actualizaciones: enlazada"

destino=/repo/public/firmware/pantalla
mkdir -p "$destino"
cp /tmp/salida/epaper_receptor.ino.bootloader.bin "$destino/bootloader.bin"
cp /tmp/salida/epaper_receptor.ino.partitions.bin "$destino/particiones.bin"
cp /tmp/salida/epaper_receptor.ino.bin "$destino/programa.bin"
cp "$(find /root/.arduino15/packages/esp32/hardware -name boot_app0.bin | head -1)" "$destino/boot_app0.bin"

version=$(sed -n 's/^#define FW_API *"\([^"]*\)".*/\1/p' /repo/herramientas/pantalla-epaper/firmware/epaper_receptor/epaper_receptor.ino)
md5=$(md5sum "$destino/programa.bin" | cut -d" " -f1)
bytes=$(stat -c %s "$destino/programa.bin")
cat > "$destino/manifiesto.json" <<JSON
{
  "version": "$version",
  "chip": "ESP32-S3",
  "md5": "$md5",
  "bytes": $bytes,
  "partes": [
    { "archivo": "bootloader.bin", "direccion": 0 },
    { "archivo": "particiones.bin", "direccion": 32768 },
    { "archivo": "boot_app0.bin", "direccion": 57344 },
    { "archivo": "programa.bin", "direccion": 65536 }
  ]
}
JSON
ls -l "$destino"
