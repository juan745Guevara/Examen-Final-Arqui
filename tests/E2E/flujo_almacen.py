"""
Prueba E2E en navegador (Playwright) del flujo de ALMACEN desde un celular:
login legacy -> menú -> salida con el buscador (términos con ';') -> traslado -> botones Cerrar/Cancelar.

GRABA DE VERDAD: correrla SOLO contra un servidor que apunte a una copia *PRUEBAS* (ver tests/E2E/README.md).

Uso:
    python tests/E2E/flujo_almacen.py [--url http://127.0.0.1:8001] [--capturas storage/logs/e2e]
Sale con código 0 si todo pasó; imprime los DUAL grabados para verificarlos en la base.
"""
import argparse
import re
import sys
from pathlib import Path

from playwright.sync_api import Page, expect, sync_playwright

USUARIO, CLAVE = 'ALMACEN.PRUEBA', 'Bodega2025'
ORIGEN, DESTINO = 'Ajinomen Gallina 50g', 'Ajinomen Gallina Picante 50g'

resultados: list[tuple[str, bool, str]] = []


def paso(nombre: str):
    def decorador(funcion):
        def envoltura(*args, **kwargs):
            try:
                detalle = funcion(*args, **kwargs) or ''
                resultados.append((nombre, True, detalle))
                print(f'  OK    {nombre} {detalle}')
            except Exception as error:  # noqa: BLE001 - se informa y se sigue con el resumen
                resultados.append((nombre, False, str(error).splitlines()[0]))
                print(f'  FALLA {nombre}: {str(error).splitlines()[0]}')
                raise
        return envoltura
    return decorador


def elegir_en_buscador(page: Page, texto: str, fila: str) -> None:
    """Busca con términos separados por ';' en el modal y acepta la fila que contiene `fila`."""
    modal = page.locator('#buscador-productos')
    expect(modal).to_be_visible()
    page.fill('#buscador-q', texto)
    page.press('#buscador-q', 'Enter')
    opcion = page.locator('#buscador-lista tr', has_text=fila)
    expect(opcion).to_have_count(1, timeout=10_000)
    # Todos los resultados cumplen todos los términos.
    for detalle in page.locator('#buscador-lista tr').all_inner_texts():
        for termino in texto.split(';'):
            assert termino.strip().lower() in detalle.lower(), f'"{detalle}" no contiene "{termino}"'
    opcion.click()
    modal.locator('[data-accion="aceptar"]').click()
    expect(modal).to_be_hidden()


def abrir_menu(page: Page) -> None:
    boton = page.locator('#menu-boton')
    if boton.is_visible():
        boton.click()


def main() -> int:
    argumentos = argparse.ArgumentParser()
    argumentos.add_argument('--url', default='http://127.0.0.1:8001')
    argumentos.add_argument('--capturas', default='storage/logs/e2e')
    argumentos.add_argument('--canal', default='chrome', help='chrome (instalado) o chromium (playwright install)')
    opciones = argumentos.parse_args()
    base = opciones.url.rstrip('/')
    capturas = Path(opciones.capturas)
    capturas.mkdir(parents=True, exist_ok=True)
    errores_consola: list[str] = []
    duales: dict[str, str] = {}

    with sync_playwright() as p:
        navegador = p.chromium.launch(headless=True, channel=None if opciones.canal == 'chromium' else opciones.canal)
        contexto = navegador.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True,
                                         device_scale_factor=2, locale='es-PE')
        page = contexto.new_page()
        page.on('console', lambda m: m.type == 'error' and errores_consola.append(m.text))
        page.on('pageerror', lambda e: errores_consola.append(str(e)))

        @paso('1. Login legacy con usuario ALMACEN')
        def login():
            page.goto(f'{base}/login')
            page.fill('input[name="username"]', USUARIO.lower())
            page.fill('input[name="password"]', CLAVE)
            page.click('button[type="submit"]')
            page.wait_for_url(re.compile(r'/almacen/nuevo$'))
            page.screenshot(path=capturas / '1-login-almacen.png', full_page=True)
            return f'-> {page.url}'

        @paso('2. Menú de ALMACEN: sin opciones de ADMIN, con Entradas/Salidas y Traslados')
        def menu():
            abrir_menu(page)
            nav = page.locator('nav')
            for opcion in ['Entradas/Salidas', 'Traslados', 'Ajuste de stock']:
                expect(nav.get_by_role('link', name=opcion)).to_be_visible()
            for prohibida in ['Cuentas', 'Registro', 'Estado']:
                expect(nav.get_by_role('link', name=prohibida, exact=True)).to_have_count(0)
            page.screenshot(path=capturas / '2-menu-almacen.png', full_page=True)
            nav.get_by_role('link', name='Entradas/Salidas').click()
            page.wait_for_url(re.compile(r'/movimientos/nuevo$'))

        @paso('3. Salida por Merma con el buscador (términos "ajinomen;gallina")')
        def salida():
            page.wait_for_load_state('networkidle')
            expect(page.locator('#mov-movimiento option', has_text='Merma')).to_have_count(1)
            page.fill('#mov-documento', 'E2E001')
            page.fill('#mov-detalle', 'PRUEBA E2E')
            page.click('#mov-abrir-buscador')
            elegir_en_buscador(page, 'ajinomen;gallina', ORIGEN)
            page.fill('#mov-cantidad', '1')
            page.click('#mov-agregar')
            expect(page.locator('#mov-items tr')).to_have_count(1)
            expect(page.locator('#mov-registrar')).to_be_enabled()
            page.screenshot(path=capturas / '3-salida-lista.png', full_page=True)
            page.click('#mov-registrar')
            mensaje = page.locator('#mov-mensaje')
            expect(mensaje).to_contain_text('registrada', timeout=15_000)
            expect(mensaje).to_contain_text('DUAL')
            page.screenshot(path=capturas / '4-salida-registrada.png', full_page=True)
            duales['salida'] = re.search(r'DUAL (\d+)', mensaje.inner_text()).group(1)
            expect(page.locator('#mov-items tr')).to_have_count(0)  # la lista queda limpia
            return f'DUAL {duales["salida"]}'

        @paso('4. Traslado entre productos del almacén 20801')
        def traslado():
            abrir_menu(page)
            page.locator('nav').get_by_role('link', name='Traslados').click()
            page.wait_for_url(re.compile(r'/traslados/nuevo$'))
            page.wait_for_load_state('networkidle')
            origen, destino = page.locator('#tras-origen'), page.locator('#tras-destino')
            origen.locator('[data-accion="buscar"]').click()
            elegir_en_buscador(page, 'ajinomen;gallina', ORIGEN)
            origen.locator('[data-campo="cantidad"]').fill('1')
            destino.locator('[data-accion="buscar"]').click()
            elegir_en_buscador(page, 'ajinomen;picante', DESTINO)
            expect(destino.locator('[data-campo="cantidad"]')).to_have_value('1')  # copia la cantidad de origen
            page.screenshot(path=capturas / '5-traslado-listo.png', full_page=True)
            page.click('#tras-trasladar')
            mensaje = page.locator('#tras-mensaje')
            expect(mensaje).to_contain_text('Traslado registrado', timeout=15_000)
            page.screenshot(path=capturas / '6-traslado-registrado.png', full_page=True)
            encontrado = re.search(r'DUAL (\d+)', mensaje.inner_text())
            duales['traslado'] = encontrado.group(1) if encontrado else '?'
            return f'DUAL {duales["traslado"]}'

        @paso('5. Cerrar y Cancelar no llevan a una página prohibida (403)')
        def botones():
            for url, boton in [('/traslados/nuevo', '#tras-cerrar'), ('/movimientos/nuevo', '#mov-cancelar')]:
                page.goto(f'{base}/cuentas')  # enlace viejo a una página de ADMIN
                page.goto(f'{base}{url}')
                with page.expect_response(lambda r: r.request.is_navigation_request()) as respuesta:
                    page.click(boton)
                estado = respuesta.value.status
                assert estado != 403, f'{boton} llevó a {respuesta.value.url} y respondió 403'
            return 'sin 403'

        @paso('6. Sin errores de JavaScript en la consola')
        def consola():
            reales = [e for e in errores_consola if '403' not in e]  # el 403 de /cuentas del paso 5 es esperado
            assert not reales, ' | '.join(reales)

        try:
            for prueba in (login, menu, salida, traslado, botones, consola):
                try:
                    prueba()
                except Exception:  # noqa: BLE001 - un paso fallido no impide los independientes
                    if prueba in (login, menu):
                        break
        finally:
            page.screenshot(path=capturas / 'final.png', full_page=True)
            navegador.close()

    fallidos = [r for r in resultados if not r[1]]
    print(f'\n{len(resultados) - len(fallidos)} de {len(resultados)} pasos OK. Capturas en {capturas}.')
    if duales:
        print('DUAL grabados: ' + ', '.join(f'{k}={v}' for k, v in duales.items()))
    return 1 if fallidos else 0


if __name__ == '__main__':
    sys.exit(main())
