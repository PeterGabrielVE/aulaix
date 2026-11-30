---
adr: 0016
título: Sesiones de asistencia como agregado, unicidad parcial por nivel y resúmenes CQRS ligeros
estado: propuesta
fecha: 2026-11-30
spec: 018-asistencia
---

# ADR 0016 — Sesiones de asistencia como agregado, unicidad parcial por nivel y resúmenes CQRS ligeros

## Contexto

[SPEC-018](../018-asistencia/requirements.md) introduce el módulo `Attendance`
para gestionar el pase de lista diario en Educación Inicial y Primaria y el
pase por materia en Media General, junto con justificaciones a posteriori,
protección de lapsos cerrados con auditoría, alertas de riesgo al bajar del
75 % (Reglamento LOE) e integración del resumen en boletas (SPEC-012).

Tres decisiones arquitectónicas tienen alternativas reales con impacto
duradero en el esquema PostgreSQL, la concurrencia y el rendimiento
(`ASI-NF01`, `ASI-NF02`):

1. Cómo modelar el límite de consistencia en escritura (agregado).
2. Cómo garantizar en PostgreSQL que no existan sesiones duplicadas cuando
   `subject_id` es `NULL` (Inicial/Primaria) o `NOT NULL` (Media General).
3. Cómo calcular resúmenes por estudiante, sección, lapso y materia sin
   deriva de contadores ni sobrecarga de memoria.

## Decisión

### 1. `AttendanceSession` como único agregado raíz (cabecera + asientos)

Toda escritura de pase de lista y toda justificación pasa por el agregado
`AttendanceSession`, persistido en dos tablas con RLS (`attendance_sessions`
y `attendance_records`):

- `attendance_sessions` representa la unidad natural del pase de lista:
  `(institution_id, section_id, subject_id?, occurred_on, school_year_id, term)`.
- `attendance_records` guarda el asiento de cada estudiante dentro de esa
  sesión (`student_id`, `status`, `note`, `justified_by`, `justified_at`).

Al guardar o actualizar una sesión, el repositorio adquiere bloqueo de fila
(`SELECT ... FOR UPDATE`) si la sesión ya existe o captura la carrera de
inserción simultánea dentro de la transacción (`TransactionManager`),
actualizando los asientos en bloque (sin N+1). La auditoría (`ASI-R09.1`)
registra un único evento por sesión o por operación de justificación, en
lugar de generar 40 entradas de bitácora por cada pase de lista.

### 2. Dos índices únicos parciales en PostgreSQL para `subject_id` nulo vs no nulo

En SQL estándar y en índices `UNIQUE` clásicos de PostgreSQL, dos filas con
`subject_id IS NULL` se consideran distintas y permitirían duplicar la
jornada diaria de Inicial/Primaria. En lugar de inventar un `subject_id = 0`
centinela (que rompe integridad referencial con `subjects`), se crean dos
índices únicos parciales explícitos:

```sql
CREATE UNIQUE INDEX attendance_sessions_daily_unique
    ON attendance_sessions (institution_id, section_id, occurred_on)
    WHERE subject_id IS NULL;

CREATE UNIQUE INDEX attendance_sessions_subject_unique
    ON attendance_sessions (institution_id, section_id, subject_id, occurred_on)
    WHERE subject_id IS NOT NULL;
```

Y sobre `attendance_records`:
- `UNIQUE (institution_id, attendance_session_id, student_id)`.
- `CHECK (status IN ('present', 'absent', 'late', 'justified'))`.
- `CHECK (status <> 'justified' OR (note IS NOT NULL AND char_length(btrim(note)) > 0))`.

### 3. CQRS ligero (A-08) para resúmenes y alertas, compartiendo el cálculo en Dominio

Las pantallas de alertas (`ASI-R05.6`), la ficha del estudiante (`ASI-R06.1`)
y la emisión de boletas (`ASI-R07`) leen mediante *query services* de solo
lectura que ejecutan una única agregación SQL con `COUNT(*) FILTER (WHERE
status = ...)` agrupada por estudiante, lapso y (si aplica) materia, siempre
bajo la RLS activa de la transacción.

Los conteos agregados se entregan al value object de dominio
`AttendanceSummary` (`src/Attendance/Domain/AttendanceSummary.php`), que es la
**única** fuente de verdad de la fórmula de asistencia efectiva
`(Presente + Tardanza + Justificada) / Total × 100` (redondeada a 1 decimal)
y del umbral de alerta (`< 75.0 %`).

## Alternativas descartadas

| Tema | Alternativa descartada | Por qué se descarta |
|------|------------------------|---------------------|
| Agregado | Tabla plana `attendance_records` sin `attendance_sessions` | Obliga a repetir `section_id`, `subject_id`, `term`, `occurred_on` y `closed_term_correction_reason` en cada fila, dificulta el bloqueo atómico del pase de lista completo y complica saber cuántas sesiones hubo o auditar a nivel de jornada. |
| Unicidad con `NULL` | Usar `subject_id = 0` como centinela para Inicial/Primaria | Impide una clave foránea real `FOREIGN KEY (subject_id) REFERENCES subjects(id)` y contamina el dominio con IDs mágicos. |
| Unicidad con `NULL` | `UNIQUE NULLS NOT DISTINCT` únicamente | Válido en Postgres 15+, pero dos índices parciales comunican explícitamente las dos modalidades de negocio (diaria vs por materia) y optimizan directamente las búsquedas por cada patrón de acceso. |
| Resúmenes y alertas | Tabla materializada / contadores denormalizados por estudiante y lapso | Introduce riesgo de desincronización ante justificaciones a posteriori, correcciones en lapso cerrado o cambios de sección; con los índices adecuados en Postgres, la agregación en línea sobre una sección de 40 × 60 = 2.400 filas tarda < 15 ms (muy por debajo del presupuesto de 500 ms de `ASI-NF02`). |
| Resúmenes y alertas | Hidratar todos los agregados `AttendanceSession` en PHP para sumar | Violaría `ASI-NF02` al cargar miles de entidades para un panel consolidado o una emisión en lote de 40 boletas. |

## Consecuencias

- **Positivas:** atomicidad real del pase de lista, integridad estricta a
  nivel de base de datos sin centinelas, auditoría limpia a nivel de sesión,
  una única fórmula de porcentaje/riesgo en PHP puro (testable sin base de
  datos) y latencias muy inferiores a 500 ms incluso en emisión en lote de
  boletas.
- **Costes asumidos:** las justificaciones a posteriori por rango (`ASI-R03.3`)
  cargan las sesiones afectadas del estudiante en el rango (máximo 31 días)
  para pasar por el agregado `AttendanceSession`; con un tope de 31 días
  (típico 1–10 días de reposo) el volumen de sesiones afectadas es reducido y
  acotado.
- **Dirección de dependencias (`A-06`):** `Documents` (SPEC-012) consume
  únicamente la query pública `StudentAttendanceSummaryQuery` de
  `Attendance\Application` mediante un puerto de salida en `Documents`.
  Ningún módulo del que depende `Attendance` podrá importar `Attendance`,
  blindado en `tests/Architecture/LayersTest.php`.
