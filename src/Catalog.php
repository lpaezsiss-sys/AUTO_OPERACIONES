<?php

declare(strict_types=1);

namespace Crm;

final class Catalog
{
    /**
     * @return string[]
     */
    public static function regiones()
    {
        return array(
            'Arica y Parinacota',
            'Tarapacá',
            'Antofagasta',
            'Atacama',
            'Coquimbo',
            'Valparaíso',
            'Metropolitana de Santiago',
            "Libertador General Bernardo O'Higgins",
            'Maule',
            'Ñuble',
            'Biobío',
            'La Araucanía',
            'Los Ríos',
            'Los Lagos',
            'Aysén',
            'Magallanes y la Antártica Chilena',
        );
    }

    /**
     * @return string[]
     */
    public static function industriasComerciales()
    {
        return array(
            'Packing de frutas',
            'Viñas y bodegas',
            'Bebidas gaseosas',
            'Vinos y licores',
            'Agroindustrias',
            'Jugos y bebidas',
            'Alimentos y conservas',
            'Industria manufacturera',
            'Otros sectores',
        );
    }

    /**
     * Valores ya usados en fichas; se conservan para no reetiquetar datos.
     *
     * @return string[]
     */
    public static function industriasLegacy()
    {
        return array(
            'Alimentos',
            'Bebidas',
            'Agroindustria',
            'Envasado y embalaje',
            'Packaging',
            'Farmacéutica',
            'Química',
            'Minería',
            'Logística',
            'Otro',
        );
    }

    /**
     * @return string[]
     */
    public static function industrias()
    {
        $out = self::industriasComerciales();
        foreach (self::industriasLegacy() as $legacy) {
            if (!in_array($legacy, $out, true)) {
                $out[] = $legacy;
            }
        }
        return $out;
    }

    /**
     * @return string[]
     */
    public static function origenes()
    {
        return array(
            'feria',
            'whatsapp',
            'linkedin',
            'referido',
            'web',
            'prospeccion',
            'llamada',
            'telefono',
            'email',
            'visita',
            'otro',
        );
    }

    /**
     * @return array
     */
    public static function origenEtiquetas()
    {
        return array(
            'feria' => 'Feria',
            'whatsapp' => 'WhatsApp',
            'linkedin' => 'LinkedIn',
            'referido' => 'Referido',
            'web' => 'Página web',
            'prospeccion' => 'Prospección directa',
            'llamada' => 'Llamada',
            'telefono' => 'Teléfono',
            'email' => 'Email',
            'visita' => 'Visita',
            'otro' => 'Otro',
        );
    }

    /**
     * @param string $origen
     * @return string
     */
    public static function etiquetaOrigen($origen)
    {
        $k = crm_lower(trim((string) $origen));
        $map = self::origenEtiquetas();
        return isset($map[$k]) ? $map[$k] : (string) $origen;
    }

    /**
     * @return string[]
     */
    public static function canales()
    {
        return array('whatsapp', 'email', 'telefono', 'web', 'linkedin', 'visita', 'feria');
    }

    /**
     * @return string[]
     */
    public static function etapas()
    {
        return array('prospecto', 'calificacion', 'propuesta', 'negociacion', 'ganada', 'perdida');
    }

    /**
     * @param string $etapa
     * @return string
     */
    public static function etiquetaEtapa($etapa)
    {
        $map = array(
            'prospecto' => 'Prospecto',
            'calificacion' => 'Calificación',
            'propuesta' => 'Propuesta',
            'negociacion' => 'Negociación',
            'ganada' => 'Ganada',
            'perdida' => 'Perdida',
        );
        $k = crm_lower(trim((string) $etapa));
        return isset($map[$k]) ? $map[$k] : (string) $etapa;
    }

    /**
     * @return array
     */
    public static function etapasEtiquetas()
    {
        $out = array();
        foreach (self::etapas() as $et) {
            $out[$et] = self::etiquetaEtapa($et);
        }
        return $out;
    }

    /**
     * @return string[]
     */
    public static function cotizacionEstados()
    {
        return array('borrador', 'enviada', 'aceptada', 'rechazada', 'vencida');
    }

    /**
     * @return string[]
     */
    public static function itemTipos()
    {
        return array('producto', 'servicio', 'a_pedido');
    }

    /**
     * @return string[]
     */
    public static function monedas()
    {
        return array('CLP', 'USD', 'UF', 'EUR');
    }

    /**
     * @return string[]
     */
    public static function actividadTipos()
    {
        return array('llamada', 'reunion', 'correo', 'nota', 'tarea', 'email', 'whatsapp', 'visita');
    }

    /**
     * @return string[]
     */
    public static function actividadEstados()
    {
        return array('pendiente', 'realizada', 'completada', 'cancelada');
    }

    /**
     * @param string $value
     * @param string[] $allowed
     * @param string $field
     * @return string
     */
    public static function inList($value, array $allowed, $field)
    {
        $value = crm_lower(trim((string) $value));
        if (!in_array($value, $allowed, true)) {
            Http::fail('Valor inválido para ' . $field);
        }
        return $value;
    }

    /**
     * @return array
     */
    public static function all()
    {
        return array(
            'regiones' => self::regiones(),
            'industrias' => self::industrias(),
            'industrias_comerciales' => self::industriasComerciales(),
            'origenes' => self::origenes(),
            'origen_etiquetas' => self::origenEtiquetas(),
            'canales' => self::canales(),
            'etapas' => self::etapas(),
            'etapa_etiquetas' => self::etapasEtiquetas(),
            'cotizacion_estados' => self::cotizacionEstados(),
            'item_tipos' => self::itemTipos(),
            'monedas' => self::monedas(),
            'actividad_tipos' => self::actividadTipos(),
            'actividad_estados' => self::actividadEstados(),
            'iva_pct' => crm_iva_pct(),
        );
    }
}
