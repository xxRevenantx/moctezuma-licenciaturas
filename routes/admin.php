<?php

use App\Http\Controllers\Admin\AccionController;
use App\Http\Controllers\ActaExamenProfesionalController;
use App\Http\Controllers\Admin\AsignarGeneracionController;
use App\Http\Controllers\Admin\CuatrimestreController;
use App\Http\Controllers\Admin\DirectivoController;
use App\Http\Controllers\Admin\GeneracionController;
use App\Http\Controllers\Admin\GrupoController;
use App\Http\Controllers\Admin\HistorialAcademicoAlumnoController;
use App\Http\Controllers\Admin\InscripcionController;
use App\Http\Controllers\Admin\LicenciaturaController;
use App\Http\Controllers\Admin\PeriodoController;
use App\Http\Controllers\Admin\SeleccionarModalidadController;
use App\Http\Controllers\Admin\SubmoduloController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WordController;
use App\Http\Controllers\Admin\ExpedicionMatriculasController;
use App\Http\Controllers\Admin\FotografiaEstudianteController;
use App\Http\Controllers\CiudadController;
use App\Http\Controllers\BoletaController;
use App\Http\Controllers\AcademicDocumentController;
use App\Http\Controllers\AcademicListaProfesorController;
use App\Http\Controllers\CalificacionesDocenteController;
use App\Http\Controllers\ConstanciaController;
use App\Http\Controllers\DocumentacionController;
use App\Http\Controllers\DocumentoIdentidadController;
use App\Http\Controllers\DocumentoIdentidadFuenteController;
use App\Http\Controllers\DocumentosUnificadosController;
use App\Http\Controllers\ExpedientesIdentidadController;
use App\Http\Controllers\EscuelaController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\EstudianteController;
use App\Http\Controllers\EstadisticaLicenciaturasController;
use App\Http\Controllers\EstadisticaGeneralGradosController;
use App\Http\Controllers\ListaNominalGradosController;

use App\Http\Controllers\HorarioGeneralController;
use App\Http\Controllers\PlantillaDocenteLicenciaturaController;
use App\Http\Controllers\ListaProfesorChecklistController;
use App\Http\Controllers\ListaProfesorController;
use App\Http\Controllers\MateriaController;
use App\Http\Controllers\MesController;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\ProfesorController;
use App\Http\Controllers\ReporteGeneracionController;
use App\Http\Controllers\GeneradorListasController;
use App\Livewire\Admin\Licenciaturas\SeleccionarModalidad;
use App\Livewire\Admin\Usuarios\MostrarUsuarios;
use App\Models\Generacion;
use Illuminate\Support\Facades\Route;

// Route::get('/admin', function () {
//     return view('admin.dashboard');
// })->middleware(['auth'])->name('admin.dashboard');




Route::middleware(['auth'])->group(function () {


    Route::view('dashboard', 'dashboard')->middleware(['auth', 'verified'])->name('dashboard');

    Route::resource('escuela', EscuelaController::class)->middleware('can:admin.administracion')->names('admin.escuela');


    Route::get('/fotografias-estudiantes/{inscripcion}', [FotografiaEstudianteController::class, 'show'])
        ->middleware('can:admin.administracion')
        ->name('admin.fotografias.estudiante');

    // DOCUMENTACIÓN
    // GENERADOR DE LISTAS PRO (módulo independiente de Listas Generales)
    Route::view('/generador-listas', 'admin.documentacion.generador-listas')->middleware('can:admin.administracion')->name('admin.generador-listas');
    Route::post('/generador-listas/exportar', [GeneradorListasController::class, 'exportar'])->middleware('can:admin.administracion')->name('admin.generador-listas.exportar');

    Route::get('/listas-generales', [DocumentacionController::class, 'listasGenerales'])->middleware('can:admin.administracion')->name('admin.listas-generales');
    Route::view('/control-matriculas', 'admin.documentacion.control-matriculas.index')->middleware('can:admin.administracion')->name('admin.control-matriculas');
    Route::view('/control-matriculas/expedicion', 'admin.documentacion.control-matriculas.expedicion')->middleware('can:admin.administracion')->name('admin.control-matriculas.expedicion');
    Route::get('/control-matriculas/plantilla', [\App\Http\Controllers\ControlMatriculasExportController::class, 'plantilla'])->middleware('can:admin.administracion')->name('admin.control-matriculas.plantilla');
    Route::get('/control-matriculas/exportar/{formato}', \App\Http\Controllers\ControlMatriculasExportController::class)->whereIn('formato',['pdf','word','excel'])->middleware('can:admin.administracion')->name('admin.control-matriculas.exportar');
    Route::view('/control-folios', 'admin.documentacion.control-folios.index')->middleware('can:admin.administracion')->name('admin.control-folios');
    Route::get('/control-folios/exportar/{formato}', \App\Http\Controllers\ControlFoliosExportController::class)->whereIn('formato', ['pdf','word','excel'])->middleware('can:admin.administracion')->name('admin.control-folios.exportar');
    Route::get('/constancias', [DocumentacionController::class, 'constancias'])->middleware('can:admin.administracion')->name('admin.constancias');
    Route::get('/boletas', [DocumentacionController::class, 'boletas'])->middleware('can:admin.administracion')->name('admin.boletas');
    Route::post('/boletas/exportar', [BoletaController::class, 'exportar'])->middleware('can:admin.administracion')->name('admin.boletas.exportar');
    Route::get('/documentacion', [DocumentacionController::class, 'documentacion'])->middleware('can:admin.administracion')->name('admin.documentacion');

    // ACTA DE EXAMEN PROFESIONAL PRO 2.0: no interfiere con las rutas legacy.
    Route::get('/actas-examen-pro/{acta}/pdf', [ActaExamenProfesionalController::class, 'pdf'])->middleware('can:admin.administracion')->name('admin.actas-examen.pdf');
    Route::get('/actas-examen-pro/{acta}/word', [ActaExamenProfesionalController::class, 'word'])->middleware('can:admin.administracion')->name('admin.actas-examen.word');
    Route::post('/actas-examen-pro/exportar', [ActaExamenProfesionalController::class, 'exportar'])->middleware('can:admin.administracion')->name('admin.actas-examen.exportar');

    // Expedición de matrículas SEG (solo lectura y descargas durante las fases 1 y 2).
    Route::post('/documentacion/expedicion-matriculas/descargar', [ExpedicionMatriculasController::class, 'descargar'])
        ->middleware('can:admin.administracion')->name('admin.documentacion.expedicion-matriculas.descargar');
    Route::get('/reportes/generacion/pdf', [ReporteGeneracionController::class, 'pdf'])->middleware('can:admin.administracion')->name('admin.reportes.generacion.pdf');
    Route::get('/reportes/generacion/excel', [ReporteGeneracionController::class, 'excel'])->middleware('can:admin.administracion')->name('admin.reportes.generacion.excel');
    Route::get('/reportes/generacion/word', [ReporteGeneracionController::class, 'word'])->middleware('can:admin.administracion')->name('admin.reportes.generacion.word');


    Route::get('/estadistica-licenciaturas/pdf', [EstadisticaLicenciaturasController::class, 'pdf'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-licenciaturas.pdf');

    Route::get('/estadistica-licenciaturas/excel', [EstadisticaLicenciaturasController::class, 'excel'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-licenciaturas.excel');

    Route::get('/estadistica-licenciaturas/word', [WordController::class, 'estadistica'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-licenciaturas.word');


    // Panel de avance académico supervisado (administración exclusivamente).
    Route::view('/control-avance-academico', 'admin.avance-academico.index')
        ->middleware('can:admin.administracion')->name('admin.avance-academico');

    // Estadística General por Grados PRO (reporte independiente de la estadística completa).
    Route::get('/estadistica-grados/pdf', [EstadisticaGeneralGradosController::class, 'pdf'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-grados.pdf');
    Route::get('/estadistica-grados/word', [EstadisticaGeneralGradosController::class, 'word'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-grados.word');
    Route::get('/estadistica-grados/excel', [EstadisticaGeneralGradosController::class, 'excel'])
        ->middleware('can:admin.administracion')
        ->name('admin.estadistica-grados.excel');

    // Listas nominales por licenciatura y grado, sólo usuarios de Control Escolar.
    Route::get('/lista-nominal-grados/pdf', [ListaNominalGradosController::class, 'pdf'])
        ->middleware('can:admin.administracion')->name('admin.lista-nominal-grados.pdf');
    Route::get('/lista-nominal-grados/word', [ListaNominalGradosController::class, 'word'])
        ->middleware('can:admin.administracion')->name('admin.lista-nominal-grados.word');
    Route::get('/lista-nominal-grados/excel', [ListaNominalGradosController::class, 'excel'])
        ->middleware('can:admin.administracion')->name('admin.lista-nominal-grados.excel');

    ////////
    Route::resource('usuarios', UserController::class)->middleware('can:admin.usuarios')->names('admin.usuarios');

    // Estudiantes
    Route::get('estudiante', [EstudianteController::class, 'index'])->middleware('can:admin.administracion')->name('admin.estudiante');


    Route::resource('acciones', AccionController::class)->middleware('can:admin.administracion')->names('admin.acciones');

    Route::resource('estados', EstadoController::class)->middleware('can:admin.administracion')->names('admin.estados');

    Route::resource('ciudades', CiudadController::class)->middleware('can:admin.administracion')->names('admin.ciudades');

    Route::resource('asignacion-de-licenciaturas', LicenciaturaController::class)->middleware('can:admin.administracion')->names('admin.asignacion.licenciaturas');

    Route::resource('directivos', DirectivoController::class)->middleware('can:admin.administracion')->names('admin.directivos');

    Route::resource('cuatrimestres', CuatrimestreController::class)->middleware('can:admin.administracion')->names('admin.cuatrimestres');

    Route::get('grupos', [GrupoController::class, 'index'])->middleware('can:admin.administracion')->name('admin.grupos.index');

    Route::resource('periodos-escolares', PeriodoController::class)->middleware('can:admin.administracion')->names('admin.periodos');

    Route::resource('crear-generacion', GeneracionController::class)->middleware('can:admin.generaciones')->names('admin.generaciones');

    Route::resource('asignar-generacion', AsignarGeneracionController::class)->middleware('can:admin.asignar.generacion')->names('admin.asignar.generacion');




    Route::get('/profesores', [ProfesorController::class, 'index'])->middleware('can:admin.administracion')->name('admin.profesor.index');
    Route::get('/lista-profesores', [ProfesorController::class, 'lista_profesores'])->middleware('can:admin.administracion')->name('admin.profesor.lista_profesores');
    Route::post('/lista-profesores/masivas', [AcademicListaProfesorController::class, 'masivas'])->middleware('can:admin.administracion')->name('admin.profesor.listas.masivas');
    Route::post('/lista-profesores/zip-institucional', [AcademicListaProfesorController::class, 'zipInstitucional'])->middleware('can:admin.administracion')->name('admin.profesor.listas.zip');
    Route::get('/lista-profesores/checklist/preview', [ListaProfesorChecklistController::class, 'preview'])->middleware('can:admin.administracion')->name('admin.profesor.checklist.preview');
    Route::get('/lista-profesores/checklist/pdf', [ListaProfesorChecklistController::class, 'pdf'])->middleware('can:admin.administracion')->name('admin.profesor.checklist.pdf');
    Route::get('/lista-profesores/checklist/word', [ListaProfesorChecklistController::class, 'word'])->middleware('can:admin.administracion')->name('admin.profesor.checklist.word');
    Route::get('/lista-profesores/checklist/excel', [ListaProfesorChecklistController::class, 'excel'])->middleware('can:admin.administracion')->name('admin.profesor.checklist.excel');
    Route::get('/credencial-profesor', [ProfesorController::class, 'credencial_profesor'])->middleware('can:admin.administracion')->name('admin.profesor.credencial_profesor');



    // PLANTILLA DOCENTE POR LICENCIATURA PRO (PDF, Word y Excel).
    // Revisar con: php artisan route:list --name=plantilla-docente
    // Es necesario actualizar este archivo junto a la vista y limpiar la caché de rutas.
    Route::view('/plantilla-docente', 'admin.plantilla-docente.index')->middleware('can:admin.administracion')->name('admin.plantilla-docente.index');
    Route::get('/plantilla-docente/preview', [PlantillaDocenteLicenciaturaController::class, 'preview'])->middleware('can:admin.administracion')->name('admin.plantilla-docente.preview');
    Route::get('/plantilla-docente/pdf', [PlantillaDocenteLicenciaturaController::class, 'pdf'])->middleware('can:admin.administracion')->name('admin.plantilla-docente.pdf');
    Route::get('/plantilla-docente/word', [PlantillaDocenteLicenciaturaController::class, 'word'])->middleware('can:admin.administracion')->name('admin.plantilla-docente.word');
    Route::get('/plantilla-docente/excel', [PlantillaDocenteLicenciaturaController::class, 'excel'])->middleware('can:admin.administracion')->name('admin.plantilla-docente.excel');

    Route::resource('horario-general', HorarioGeneralController::class)->middleware('can:admin.administracion')->names('admin.horario-general');
    Route::view('/asignacion-docente', 'admin.asignacion-docente.index')->middleware('can:admin.administracion')->name('admin.asignacion-docente.index');
    Route::get('/calificaciones-docente', [CalificacionesDocenteController::class, 'index'])->middleware('can:calificaciones-docente.ver')->name('admin.calificaciones-docente.index');
    Route::get('/calificaciones-docente/reporte/pdf', [CalificacionesDocenteController::class, 'pdf'])->middleware('can:calificaciones-docente.ver')->name('admin.calificaciones-docente.pdf');
    Route::get('/calificaciones-docente/reporte/excel', [CalificacionesDocenteController::class, 'excel'])->middleware('can:calificaciones-docente.ver')->name('admin.calificaciones-docente.excel');
    Route::resource('materias', MateriaController::class)->middleware('can:admin.administracion')->names('admin.materia');


    // RUTAS WORD
    Route::get('acta-examen', [WordController::class, 'acta_examen'])->middleware('can:admin.administracion')->name('admin.word.acta-examen');


    // RUTAS PDF

    //DOCUMENTOS UNIFICADOS

    Route::get('/documentos-identidad/{documento}/ver', [DocumentoIdentidadController::class, 'ver'])
        ->middleware('can:documentos-identidad.ver')
        ->name('admin.documentos-identidad.ver');
    Route::get('/documentos-identidad/{documento}/descargar', [DocumentoIdentidadController::class, 'descargar'])
        ->middleware('can:documentos-identidad.descargar')
        ->name('admin.documentos-identidad.descargar');
    Route::get('/documentos-identidad/fuentes/{fuente}/ver', [DocumentoIdentidadFuenteController::class, 'ver'])
        ->middleware('can:documentos-identidad.ver')
        ->name('admin.documentos-identidad.fuentes.ver');
    Route::get('/documentos-identidad/fuentes/{fuente}/descargar', [DocumentoIdentidadFuenteController::class, 'descargar'])
        ->middleware('can:documentos-identidad.descargar')
        ->name('admin.documentos-identidad.fuentes.descargar');
    Route::get('/documentos-identidad/fuentes/{fuente}/paginas/{pagina}', [DocumentoIdentidadFuenteController::class, 'pagina'])
        ->whereNumber('pagina')
        ->middleware('can:documentos-identidad.ver')
        ->name('admin.documentos-identidad.fuentes.pagina');
    Route::get('/documentos/unificados_identidad/{id}', [DocumentosUnificadosController::class, 'DocumentosUnificadosAlumno'])
        ->middleware('can:documentos-identidad.descargar')
        ->name('admin.alumnos.documentos.unificar');
    Route::get('/expedientes-identidad/alumnos/{id}/zip', [ExpedientesIdentidadController::class, 'zipAlumno'])
        ->middleware('can:documentos-identidad.descargar')
        ->name('admin.expedientes-identidad.alumno.zip');
    Route::get('/expedientes-identidad/exportaciones/{descarga}/descargar', [ExpedientesIdentidadController::class, 'descargar'])
        ->middleware('can:documentos-identidad.descargar')
        ->name('admin.expedientes-identidad.exportacion.descargar');


    Route::get('/expediente/{id}', [PDFController::class, 'expediente'])->middleware('can:admin.administracion')->name('admin.pdf.expediente');

    Route::get('/historial-academico-alumno/{alumno}', HistorialAcademicoAlumnoController::class)
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.historial-academico-alumno');
    Route::get('/matricula', [PDFController::class, 'matricula'])->middleware('can:admin.administracion')->name('admin.pdf.matricula');
    Route::get('/matricula-generacion', [PDFController::class, 'matricula_generacion'])->middleware('can:admin.administracion')->name('admin.pdf.matricula-generacion');
    Route::match(['get', 'post'], '/matricula-todas', [PDFController::class, 'matricula_todas'])
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.matricula-todas');
    Route::get('/matricula-foraneos-licenciaturas', [PDFController::class, 'matricula_foraneos_licenciaturas'])
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.matricula-foraneos-licenciaturas');
    Route::get('/horario-semiescolarizada', [PDFController::class, 'horario_semiescolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.horario-semiescolarizada');
    Route::get('/horario-escolarizada', [PDFController::class, 'horario_escolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.horario-escolarizada');

    // Horario docente
    Route::get('/horario-docente-semiescolarizada', [PDFController::class, 'horario_docente_semiescolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.horario-docente-semiescolarizada');
    Route::get('/horario-docente-escolarizada', [PDFController::class, 'horario_docente_escolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.horario-docente-escolarizada');

    Route::get('/horario-general-semiescolarizada', [PDFController::class, 'horario_general_semiescolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.horario-general-semiescolarizada');

    Route::get('/documentacion/{generacion}/{documento}', [PDFController::class, 'documento_expedicion'])
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.documentacion.documento_expedicion.legacy');
    Route::match(['get', 'post'], '/expedicion-documentacion', [PDFController::class, 'documento_expedicion'])
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.documentacion.documento_expedicion');
    Route::get('/expedicion-sabanas', [PDFController::class, 'documento_sabanas'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.documento_sabanas');
    Route::get('/documento-personal', [PDFController::class, 'documento_personal'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.documento_personal');
    Route::get('/documento-oficios', [PDFController::class, 'documento_oficios'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.documento_oficios');
    Route::get('/credencial-alumno', [PDFController::class, 'credencial_alumno'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.credencial_alumno');

    Route::get('/credencial-profesor-pdf', [PDFController::class, 'credencial_profesor'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.credencial_profesor');
    Route::get('/credencial-profesor-estudiante-pdf', [PDFController::class, 'credencial_profesor_estudiante'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.credencial_profesor_estudiante');

    Route::get('/constancia', [AcademicDocumentController::class, 'constancia'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.constancia');
    Route::get('/etiquetas', [PDFController::class, 'etiquetas'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.etiquetas');


    Route::get('/lista-asistencia-escolarizada', [AcademicDocumentController::class, 'lista_asistencia_escolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.lista_asistencia_escolarizada');
    Route::get('/lista-asistencia-semiescolarizada', [AcademicDocumentController::class, 'lista_asistencia_semiescolarizada'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.lista_asistencia_semiescolarizada');
    Route::get('/lista-evaluacion', [AcademicDocumentController::class, 'lista_evaluacion'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.lista_evaluacion');

    // CALIFICACIONES DEL ALUMNO
    Route::get('/calificacion-alumno', [PDFController::class, 'calificacion_alumno'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.calificacion_alumno');
    Route::get('/calificaciones-generales', [AcademicDocumentController::class, 'calificaciones_generales'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.calificaciones_generales');

    Route::get('/justificantes/{justificante}', [PDFController::class, 'justificante'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.justificantes');

    // PDF DE ALUMNOS QUE NO TIENE DOCUMENTACIÓN
    Route::get('/alumnos-documentacion/{licenciatura}', [PDFController::class, 'alumnos_documentacion'])
        ->middleware('can:documentos-identidad.auditar')
        ->name('admin.pdf.documentacion.alumnos.documentacion');

    //ACTA DE EXAMEN
    Route::get('/acta-examen/{id}', [PDFController::class, 'acta_examen'])->middleware('can:admin.administracion')->name('admin.pdf.documentacion.acta-examen');

    // PROMEDIOS
    Route::match(['get', 'post'], '/promedios', [PDFController::class, 'promedios'])
        ->middleware('can:admin.administracion')
        ->name('admin.pdf.documentacion.promedios');


    // WORD - DOCUMENTACIÓN INTERNA
    Route::get('/word/documento-personal', [WordController::class, 'documento_personal'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.documento_personal');
    Route::get('/word/documento-oficios', [WordController::class, 'documento_oficios'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.documento_oficios');
    Route::post('/word/expedicion-documentacion', [WordController::class, 'documento_expedicion'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.documento_expedicion');
    Route::get('/word/credencial-alumno', [WordController::class, 'credencial_alumno'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.credencial_alumno');
    Route::get('/word/etiquetas', [WordController::class, 'etiquetas'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.etiquetas');
    Route::get('/word/justificantes/{justificante}', [WordController::class, 'justificante'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.justificantes');
    Route::get('/word/alumnos-documentacion/{licenciatura}', [WordController::class, 'alumnos_documentacion'])
        ->middleware('can:documentos-identidad.auditar')
        ->name('admin.word.documentacion.alumnos.documentacion');
    Route::match(['get', 'post'], '/word/promedios', [WordController::class, 'promedios'])
        ->middleware('can:admin.administracion')
        ->name('admin.word.documentacion.promedios');

    Route::prefix('licenciaturas')->group(function () {
        // Paso 1: Selección de modalidad
        Route::get('{slug_licenciatura}', [SeleccionarModalidadController::class, 'index'])->name('licenciaturas.seleccionar-modalidad');

        Route::get('{slug_licenciatura}/{slug_modalidad}/{submodulo}', [SubmoduloController::class, 'index'])->name('licenciaturas.submodulo');
    });
});
