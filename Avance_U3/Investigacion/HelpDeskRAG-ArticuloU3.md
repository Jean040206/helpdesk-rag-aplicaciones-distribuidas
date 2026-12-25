ARTÍCULOORIGINAL Recibido:Diciembre2026
Rev.Punkuri,2026 Aceptado:Diciembre2026
EVALUACIÓN COMPARATIVA DE UN ASISTENTE RAG FRENTE A UN LLM SIN
CONTEXTO EN LA GESTIÓN DE TICKETS DE SOPORTE TI: UN ESTUDIO
EXPLORATORIO CON DATOS SINTÉTICOS
ComparativeevaluationofaRAGassistantversusacontext-freeLLMinITsupportticket
management:anexploratorystudywithsyntheticdata
iD
OlortigueGil,SanderSleyther1;
iD
FloresVásquez,WalterJeanpierre1;
iD
PradoRímac,DastinJoel1;
iD
ChávezHuingo,LuisAngel1;
iD
SalinasPinedo,CarlosYampier1
1UniversidadNacionaldelSanta,Ancash,Perú.
Correspondencia:
Est.SanderSleytherOlortigueGil
0202414032@uns.edu.pe
RESUMEN
Losequiposdesoportetécnicouniversitarioatiendenincidenciasrecurrentesdeaccesos,correo,redes,equipos,software
eimpresoras.Unmodelodelenguaje(LLM)sinaccesoalconocimientoinstitucionalpuedegenerarrespuestasplausiblespero
noverificables,mientrasquelageneraciónaumentadaporrecuperación(RAG)incorporaartículosdeunabasedeconocimiento
parafundamentarlarespuesta.Elobjetivodeesteestudiofuecomparar,deformaexploratoriayreproducible,unasistenteRAG
operativofrenteaunLLMsincontextoyfrentealarecuperacióndirectadeconocimiento,enlaclasificacióndeticketssintéticos
yenlarecuperacióndeartículosrelevantes.Seconstruyóundatasetsintéticoenespañolcon18artículos(KB-EVAL-001..018)y
30casos(EVAL-001..030)distribuidosenseisservicios,tresdificultadesycuatroprioridades.Porrestriccionesdelacuotagratuita
delaAPIdeGemini(20solicitudesdiariaspormodelo),seejecutóunacorridaprincipalcon9casosestratificadosytresmétodos
(Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB),unarepeticiónypromptciego,másunacorridadeincidenciacon10casos
yunmodeloalternativo.Enlacorridaprincipal(27filas),Asistente_RAGyRecuperacion_KBclasificaroncorrectamenteservicio
ycategoríaen9/9casos(100.0%;IC9570.1–100.0%)yrecuperarontodoslosartículosrelevanteseneltop5(Recall@5=1.000;
MRR=1.000;Precision@5=0.267).LLM_Sin_Contextoobtuvo66.7%(6/9)porquetresllamadasfallaronporHTTP503otimeout;
enlosseiscasosrespondidos,suaccuracyfue100.0%(6/6).Laaccuracydeprioridadfuebajaentodoslosmétodos(22.2%en
Asistente_RAG;0%enlosdemás).SeconcluyequelarecuperaciónFULLTEXTfuefiableydeterminista,yelasistenteRAGmantuvo
un100%deéxitoenlamuestra,aunqueconn=9noesposibleatribuirsuperioridaddeclasificaciónsobreelLLMsincontexto
debidoafallosexternosdelproveedor.
Palabrasclave:generaciónaumentadaporrecuperación,modelosdelenguaje,soportetécnico,evaluaciónexperimental,Gemini,
reproducibilidad.
ABSTRACT
UniversityITsupporthandlesrecurringticketsonaccess,email,networking,hardware,software,andprinters.Alargelangua-
gemodel(LLM)withoutinstitutionalknowledgemayproduceplausiblebutunsupportedanswers,whereasretrieval-augmented
generation(RAG)groundsresponsesonknowledge-basearticles.Thisstudyaimedtocompare,inanexploratoryandreprodu-
ciblemanner,anoperationalRAGassistantwithacontext-freeLLMandwithdirectknowledgeretrievalforclassifyingsynthetic
ticketsandretrievingrelevantarticles.ASpanishsyntheticdatasetof18articlesand30casesacrosssixservices,threedifficulty
levels,andfourprioritieswasbuilt.DuetothefreeGeminiAPIquota(20dailyrequestspermodel),amainrunused9strati-
fiedcasesandthreemethods(Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB),onerepetition,andablindprompt,plusan
incidentrunwith10casesandanalternativemodel.Inthemainrun(27rows),Asistente_RAGandRecuperacion_KBcorrectly
classifiedserviceandcategoryin9/9cases(100.0%;95%CI70.1–100.0%)andretrievedallrelevantarticlesinthetop5(Recall@5=
1.000;MRR=1.000;Precision@5=0.267).LLM_Sin_Contextoreached66.7%(6/9)because3callsfailedwithHTTP503ortimeout;
onthe6caseswhereitanswered,serviceandcategoryaccuracywas100.0%(6/6).Priorityaccuracywaslowforeverymethod
(22.2%forAsistente_RAG;0%fortheothers).ItisconcludedthatFULLTEXTretrievalwasreliableanddeterministic,andtheRAG
assistantachieveda100%successrateinthesample;however,withn=9,aclassificationadvantageoverthecontext-freeLLM
cannotbeclaimedduetoexternalproviderfailures.
Keywords:retrieval-augmentedgeneration,largelanguagemodels,ITsupport,experimentalevaluation,Gemini,reproducibility.
Rev.Punkuri,2026ISSN:2810-8183 1

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
| INTRODUCCIÓN |     |     |     |     |     |     |     | 2021),siguiendocontrolesalineadosconOWASPTop10 |     |     |     |     |     |     |     |
| ------------ | --- | --- | --- | --- | --- | --- | --- | ---------------------------------------------- | --- | --- | --- | --- | --- | --- | --- |
(OWASPFoundation,2021)eintegrandolaIAconvalida-
Lagestióndeincidenciasdetecnologíadelainformación
ciónhumanaobligatoria.LaliteraturaRAGreportamejo-
(TI)enunainstituciónuniversitariaenfrentadosproble-
rasconcorpusampliosymodelosdepago,siendome-
massimultáneos:ladispersióndelregistrodesolicitudes nos frecuentes los estudios que documentan un siste-
y la pérdida de conocimiento cuando el personal técni- maoperativocompletodegestióndeticketsconrestric-
| co rota        | o no está | disponible. |              | En  | el Avance | U1 del          | pro- |               |     |             |           |       |            |      |         |
| -------------- | --------- | ----------- | ------------ | --- | --------- | --------------- | ---- | ------------- | --- | ----------- | --------- | ----- | ---------- | ---- | ------- |
|                |           |             |              |     |           |                 |      | ciones reales |     | de cuota.   | El Avance |       | U3 tuvo    | como | objeti- |
| yecto HelpDesk |           | RAG         | se documentó |     | que       | las incidencias |      |               |     |             |           |       |            |      |         |
|                |           |             |              |     |           |                 |      | vo convertir  | esa | integración |           | en un | componente |      | medi-   |
llegaban por correos, llamadas y mensajes, sin un flujo ble mediante métodos comparativos (Asistente_RAG,
único de responsabilidad ni una base de soluciones re- LLM_Sin_Contexto y Recuperacion_KB), un dataset
| utilizable. | En el | Avance | U2  | se construyó |     | una aplicación |     |     |     |     |     |     |     |     |     |
| ----------- | ----- | ------ | --- | ------------ | --- | -------------- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
sintéticoversionado,unejecutordeexperimentos,mé-
webLaravelconautenticaciónporroles,ciclodevidade
tricasautomáticas,validacióndeintegridad,evaluación
tickets,basedeconocimientoconbúsquedaFULLTEXTe humanaciega,paquetedereproducibilidadycontroles
integraciónrealconGoogleGemini,registrandocadain- deseguridad.Lapreguntadeinvestigaciónfue:¿enqué
teraccióndelasistenteenlabasededatos. medidaunasistenteRAGmejoralaclasificaciónylarecupe-
La integración de un modelo de lenguaje (LLM) en un racióndeconocimientofrenteaunLLMsincontextoentic-
flujo de soporte plantea un riesgo conocido: el modelo ketsdesoporteTI,yaquécostodelatencia,tokensydepen-
|     |     |     |     |     |     |     |     | dencia del | proveedor? |     | El objetivo | general | fue | comparar, |     |
| --- | --- | --- | --- | --- | --- | --- | --- | ---------- | ---------- | --- | ----------- | ------- | --- | --------- | --- |
puedeproducirrespuestasfluidasperoincorrectasono
|     |     |     |     |     |     |     |     | de forma | exploratoria |     | y reproducible, |     | un  | asistente | RAG |
| --- | --- | --- | --- | --- | --- | --- | --- | -------- | ------------ | --- | --------------- | --- | --- | --------- | --- |
fundamentadas(Jietal.,2023).Losmodelosbasadosen
laarquitecturaTransformer(Vaswanietal.,2017)apren- operativofrenteaunLLMsincontextoyfrentealarecu-
den regularidades estadísticas de grandes corpus, pe- peracióndirectadeconocimiento,enlaclasificaciónde
|     |     |     |     |     |     |     |     | tickets sintéticos |     | y en | la recuperación |     | de  | artículos | rele- |
| --- | --- | --- | --- | --- | --- | --- | --- | ------------------ | --- | ---- | --------------- | --- | --- | --------- | ----- |
ropresentanpropensiónalaalucinación.Lageneración
vantes.
aumentadaporrecuperación(RAG)mitigaeseriesgoal
condicionarlageneraciónadocumentosrecuperadosde
unafuenteexterna(Gaoetal.,2023;Lewisetal.,2020).
MATERIALESYMÉTODOS
Sinembargo,incorporarRAGnogarantizaporsísolome-
joresresultados:dependedelacalidaddelcorpus,dela Diseñodeinvestigación
recuperación,delprompt,delmodeloydelaevaluación.
Además,enuncontextooperativorealimportanlalaten- Se realizó un estudio comparativo, experimental y ex-
ploratoriodentrodeunúnicosistema,conmedidasre-
cia,elcostoentokens,ladisponibilidaddelproveedory
|     |     |     |     |     |     |     |     | petidas | por caso | (diseño | intrasujeto) |     | y tres | condiciones |     |
| --- | --- | --- | --- | --- | --- | --- | --- | ------- | -------- | ------- | ------------ | --- | ------ | ----------- | --- |
lavalidaciónhumanaantesdeaplicarcualquiercambio
sobreunticket. experimentales:(1)Asistente_RAG,querecuperahas-
|                 |     |      |                 |     |          |     |        | ta cinco  | artículos | activos | de     | la base | de conocimiento, |     |       |
| --------------- | --- | ---- | --------------- | --- | -------- | --- | ------ | --------- | --------- | ------- | ------ | ------- | ---------------- | --- | ----- |
| En HelpDesk     |     | RAG  | la recuperación |     | no       | usa | un ín- |           |           |         |        |         |                  |     |       |
|                 |     |      |                 |     |          |     |        | construye | un        | prompt  | con el | ticket  | y las fuentes,   |     | llama |
| dice vectorial, |     | sino | el índice       |     | FULLTEXT | de  | InnoDB |           |           |         |        |         |                  |     |       |
aGeminiypersisteclasificaciónsugerida,causaproba-
| en MariaDB |                    | sobre | cuatro | columnas |                 | del | artículo |               |              |                   |     |            |           |     |        |
| ---------- | ------------------ | ----- | ------ | -------- | --------------- | --- | -------- | ------------- | ------------ | ----------------- | --- | ---------- | --------- | --- | ------ |
|            |                    |       |        |          |                 |     |          | ble, solución | recomendada, |                   |     | confianza, | fuentes,  |     | tokens |
| (titulo,   | sintomas_problema, |       |        |          | pasos_solucion, |     |          |               |              |                   |     |            |           |     |        |
|            |                    |       |        |          |                 |     |          | y latencia;   | (2)          | LLM_Sin_Contexto, |     |            | que llama | a   | Gemi-  |
palabras_clave),conprioridadporservicio,búsqueda
|     |     |     |     |     |     |     |     | ni con el | mismo | prompt | y formato |     | de salida, | pero | sin |
| --- | --- | --- | --- | --- | --- | --- | --- | --------- | ----- | ------ | --------- | --- | ---------- | ---- | --- |
globalyrespaldoporcategoría/servicio(HelpDeskRAG,
|     |     |     |     |     |     |     |     | artículos | recuperados |     | (línea | base | de conocimiento |     | ce- |
| --- | --- | --- | --- | --- | --- | --- | --- | --------- | ----------- | --- | ------ | ---- | --------------- | --- | --- |
2026a).Estadecisiónreduceinfraestructuraymantiene
|     |     |     |     |     |     |     |     | ro); y (3) | Recuperacion_KB, |     |     | que | no llama | al LLM, | de- |
| --- | --- | --- | --- | --- | --- | --- | --- | ---------- | ---------------- | --- | --- | --- | -------- | ------- | --- |
lareproducibilidadenXAMPP,acostadenocapturarsi-
|         |           |           |     |           |     |                  |     | vuelve el       | artículo | principal |          | recuperado | y           | deriva    | servi- |
| ------- | --------- | --------- | --- | --------- | --- | ---------------- | --- | --------------- | -------- | --------- | -------- | ---------- | ----------- | --------- | ------ |
| militud | semántica | profunda. |     | En cuanto |     | a la evaluación, |     |                 |          |           |          |            |             |           |        |
|         |           |           |     |           |     |                  |     | cio y categoría |          | de dicho  | artículo |            | sin estimar | prioridad |        |
lasmétricasclásicasderecuperación—Precision@k,Re-
|     |     |     |     |     |     |     |     | (prioridad_sugerida |     |     | = null). |     | El prompt | del | experi- |
| --- | --- | --- | --- | --- | --- | --- | --- | ------------------- | --- | --- | -------- | --- | --------- | --- | ------- |
call@k,MRRyHit@k—provienendelarecuperaciónde mentoesciego(noincluyelaclasificaciónesperadanila
información(Manningetal.,2008).Paralageneraciónse
actualdelticket).Latemperaturasefijóen0.2,elmáxi-
usanjuicioshumanosoautomáticos;Esetal.(2023)pro-
modetokensdesalidaen2048yserecuperaroncomo
ponenRAGAScondimensionescomofidelidadyrelevan-
máximo5fuentes.
| cia, y Zheng | et      | al. (2023) | advierten |           | que | los evaluadores |        |     |     |     |     |     |     |     |     |
| ------------ | ------- | ---------- | --------- | --------- | --- | --------------- | ------ | --- | --- | --- | --- | --- | --- | --- | --- |
| automáticos  | basados |            | en LLM    | presentan |     | sesgos          | de po- |     |     |     |     |     |     |     |     |
Población,muestraydatasetsintético
sición,verbosidadyautopreferencia.Porello,HelpDesk
RAGseparatresplanos:accuracydeclasificacióncontra
|     |     |     |     |     |     |     |     | El corpus | y los | casos | se generaron |     | de forma | sintética |     |
| --- | --- | --- | --- | --- | --- | --- | --- | --------- | ----- | ----- | ------------ | --- | -------- | --------- | --- |
etiquetassintéticas,métricasderecuperacióncontraar-
|     |     |     |     |     |     |     |     | en español, | con | licencia | CC0 | 1.0, | y se versionaron |     | en  |
| --- | --- | --- | --- | --- | --- | --- | --- | ----------- | --- | -------- | --- | ---- | ---------------- | --- | --- |
tículos relevantes y un cuadernillo ciego de evaluación database/data/evaluacion_rag/corpus_v1.json
humanaconescala1–5enrelevancia,fidelidadyutilidad ycasos_v1.json.Elcorpuscontienetresartículospor
(HelpDeskRAG,2026b).
servicio(18artículos:KB-EVAL-001..018).Lacomposi-
Lareproducibilidadexperimentalexigedocumentarda- ción del dataset completo y del subconjunto ejecutado
enlacorridaprincipalseresumeenlatablacorrespon-
| tos, código, | configuración |     |     | y semillas |     | (Pineau | et al., |     |     |     |     |     |     |     |     |
| ------------ | ------------- | --- | --- | ---------- | --- | ------- | ------- | --- | --- | --- | --- | --- | --- | --- | --- |
diente(Tabla1).
|     |     |     |     |     |     |     |     |     |     |     | Rev.Punkuri,2026ISSN:2810-8183 |     |     |     | 2   |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | ------------------------------ | --- | --- | --- | --- |

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
Cuadro1
Composicióndeldatasetsintéticocompletoydelsubconjuntodelacorridaprincipal
Dimensión Datasetcompleto(30casos) Subconjuntoprincipal(9casos)
| Servicios  |     |     | 6servicios×5casos         |     |     | 2,2,2,1,1,1segúnservicio |     |     |
| ---------- | --- | --- | ------------------------- | --- | --- | ------------------------ | --- | --- |
| Dificultad |     |     | 10fácil,10media,10difícil |     |     | 4fácil,1media,4difícil   |     |     |
Prioridadesperada 6Baja,11Media,8Alta,5Crítica 1Baja,1Media,5Alta,2Crítica
| Artículosrelevantes/caso |     |     | 1o2 |     |     | 12artículosrelevantesentotal |     |     |
| ------------------------ | --- | --- | --- | --- | --- | ---------------------------- | --- | --- |
Corpus 18artículos(KB-EVAL-001..018) Los 18 artículos permanecen en la BD de
evaluación
LosnuevecasosdelacorridaprincipalfueronEVAL-001, heliumyGEMINI_TIMEOUT=45s.Cadacorridasevalidó
EVAL-003,EVAL-007,EVAL-009,EVAL-012,EVAL-015, con rag:validar --estricto --guardar, compro-
EVAL-017,EVAL-025yEVAL-030.Lacorridadeinciden- bandohashesSHA-256,combinacionesesperadas,inte-
cia usó los mismos nueve casos más EVAL-028 (10 ca- gridad de filas, coherencia de CSV/JSON y recálculo de
| sos). La reducción | respecto | de  | los 30 | casos originales | métricas. |     |     |     |
| ------------------ | -------- | --- | ------ | ---------------- | --------- | --- | --- | --- |
obedecióalacuotagratuitade20solicitudesdiariaspor
modelodelaAPIdeGemini.
Métricasyanálisisestadístico
Medianterag:metricssecalcularon:tasadeéxito,ac-
Tecnologías,herramientasyproteccióndedatos
curacydeservicio,categoríayprioridad(erroresynulos
La aplicación está construida con Laravel 13.40.0, cuentan como incorrectos), macro Precision, macro Re-
PHP 8.5.12, MariaDB 10.11.16, Blade y Boots- callymacroF1porcategoría,métricasderecuperación
trap 5. El experimento se ejecutó contra una (Precision@5,Recall@5,MRR,Hit@1,Hit@5),latencias(me-
base aislada (helpdesk_rag_eval_db), prepa- dia, mediana, P95, mín., máx.), tokens y confianza pro-
rada con migrate:fresh --seed, el seeder medio.Elanálisisestadísticocomplementarioseimple-
EvaluacionRagSeederylaeliminacióndeartículosfue- mentóencalcular_intervalos.php(AnexoD):inter-
ra del corpus KB-EVAL-*. Todos los usuarios, tickets y valos de confianza de Wilson al 95% para proporciones
casossonsintéticos.LaclavedeGeminipermanecióen (Wilson,1927)ybootstrappercentilal95%con10000re-
elarchivolocal.env,ignoradoporGityexcluidodelos muestrasysemilla20261221paramediasydiferencias
| artefactos. |     |     |     |     | pareadasporcaso(Efron&Tibshirani,1993).Además,se |     |     |     |
| ----------- | --- | --- | --- | --- | ------------------------------------------------ | --- | --- | --- |
generóuncuadernillociegodeevaluaciónhumanacon
|     |     |     |     |     | ítems EV-### | y rúbrica 1–5, | aunque en este | avance no |
| --- | --- | --- | --- | --- | ------------ | -------------- | -------------- | --------- |
Configuraciónyprocedimientoexperimental
serecolectaroncalificacionesreales.
| El experimento  | se     | ejecutó       | con | php artisan |     |     |     |     |
| --------------- | ------ | ------------- | --- | ----------- | --- | --- | --- | --- |
| rag:experiment, | usando | --intentos=1, |     | --espera-   |     |     |     |     |
RESULTADOS
| ms=0 y --repeticiones=1, |          |                | con pausas | entre         | llama- |     |     |     |
| ------------------------ | -------- | -------------- | ---------- | ------------- | ------ | --- | --- | --- |
| das (2 500–3             | 000 ms). | Se completaron |            | dos corridas: | la     |     |     |     |
Ejecución,erroresyvalidezinterna
| corrida principal | (u3-formal-reducido-flashlite- |     |     |     |     |     |     |     |
| ----------------- | ------------------------------ | --- | --- | --- | --- | --- | --- | --- |
2026-12-21),con9casos×3métodos×1repetición=
|     |     |     |     |     | La corrida | principal generó | 27 filas (9 casos | × 3 méto- |
| --- | --- | --- | --- | --- | ---------- | ---------------- | ----------------- | --------- |
27filas,GEMINI_MODEL=gemini-3.5-flash-lite,res- dos) con 24 exitosas y 3 errores. Las seis verificaciones
paldogemini-3.5-flashyGEMINI_TIMEOUT=120s;y
derag:validarresultaronOK(Tabla2yFig.1).Lostres
| la corrida | de incidencia | (u3-formal-reducido-2026- |     |     |     |     |     |     |
| ---------- | ------------- | ------------------------- | --- | --- | --- | --- | --- | --- |
erroresocurrieronenLLM_Sin_Contexto:EVAL-001y
12-21),con10casos×3métodos×1repetición=30fi-
EVAL-015recibieronHTTP503yEVAL-017terminócon
las,GEMINI_MODEL=gemini-helium,respaldogemini- cURL error 28tras120004ms.
Cuadro2
Verificacionesderag:validar --estricto --guardarenlacorridaprincipal
| Verificación                    |     |     |     |     |     |                                | Resultado                    |     |
| ------------------------------- | --- | --- | --- | --- | --- | ------------------------------ | ---------------------------- | --- |
| dataset_versionado_y_manifiesto |     |     |     |     |     |                                | OK                           |     |
| combinaciones_esperadas         |     |     |     |     |     |                                | OK(27esperadas/27observadas) |     |
| integridad_de_filas             |     |     |     |     |     |                                | OK(27filas)                  |     |
| resumen_manifiesto              |     |     |     |     |     |                                | OK                           |     |
| csv_coherente                   |     |     |     |     |     |                                | OK                           |     |
| metricas_coherentes             |     |     |     |     |     |                                | OK                           |     |
|                                 |     |     |     |     |     | Rev.Punkuri,2026ISSN:2810-8183 |                              | 3   |

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
Figura1.Diseñodelexperimentocomparativoyflujodedatos.
Clasificación,tasadeéxitoyrecuperacióndecono- medidas,afectadoporsustreserrores(Tabla3yFig.2).
| cimiento |     |     | Laaccuracydeprioridadfue22.2%paraAsistente_RAG |     |     |     |
| -------- | --- | --- | ---------------------------------------------- | --- | --- | --- |
(2de9:EVAL-012comoAltayEVAL-015comoCrítica)y
Enlacorridaprincipal,Asistente_RAGyRecuperacion_KB
0.0%paralosotrosmétodos.ElmacroF1porcategoría
lograron100.0%deéxitoydeaccuracydeservicioyca-
|                           |        |                   | fue 100.0% | para Asistente_RAG | y Recuperacion_KB, |     |
| ------------------------- | ------ | ----------------- | ---------- | ------------------ | ------------------ | --- |
| tegoría; LLM_Sin_Contexto | obtuvo | 66.7% en las tres |            |                    |                    |     |
y72.2%paraLLM_Sin_Contexto.
Cuadro3
Métricasdelacorridaprincipal(u3-formal-reducido-flashlite-2026-12-21;n=9pormétodo)
| Método | Ok/n Éxito | Serv. Cat. | Prio. F1 | P@5 R@5 | MRR H@1 | H@5 |
| ------ | ---------- | ---------- | -------- | ------- | ------- | --- |
Asistente_RAG 9/9 100.0% 100.0% 100.0% 22.2% 100.0% 0.267 1.000 1.000 100.0% 100.0%
| LLM_Sin_Contexto | 6/9 66.7% | 66.7% 66.7% | 0.0% 72.2% | - - | - - | -   |
| ---------------- | --------- | ----------- | ---------- | --- | --- | --- |
Recuperacion_KB 9/9 100.0% 100.0% 100.0% 0.0% 100.0% 0.267 1.000 1.000 100.0% 100.0%
Figura2.Desempeñodeclasificaciónyrecuperaciónenlacorridaprincipal(n=9pormétodo).
Rev.Punkuri,2026ISSN:2810-8183 4

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
Por dificultad, Asistente_RAG y Recuperacion_KB Latencia,tokensyconfianza
| acertaronlacategoríaen |     |                  | 4/4casosfáciles, |        |     | 1/1medioy    |                 |     |               |          |          |         |             |
| ---------------------- | --- | ---------------- | ---------------- | ------ | --- | ------------ | --------------- | --- | ------------- | -------- | -------- | ------- | ----------- |
|                        |     |                  |                  |        |     |              | Recuperacion_KB |     |               | presentó | una      | mediana | de 52 ms,   |
| 4/4 difíciles.         |     | LLM_Sin_Contexto |                  | acertó | 2/4 | fáciles, 1/1 |                 |     |               |          |          |         |             |
|                        |     |                  |                  |        |     |              | mientras        | que | Asistente_RAG |          | registró |         | una mediana |
medioy3/4difíciles;sustresfallosfueronerroresdepro-
|     |     |     |     |     |     |     | de 7 278 | ms  | y P95 | de 10 | 632 ms | (Tabla | 4 y Fig. 3). |
| --- | --- | --- | --- | --- | --- | --- | -------- | --- | ----- | ----- | ------ | ------ | ------------ |
veedorotimeout.AlrestringirLLM_Sin_Contextoasus
6 respuestas válidas (análisis de sensibilidad), su accu- LLM_Sin_Contextotuvomedianade8278ms,perosu
media(23991.33ms)yP95(126988ms)estándomina-
| racy de | servicio | y categoría | fue | 6/6 (100.0%) |     | y su accu- |     |     |     |     |     |     |     |
| ------- | -------- | ----------- | --- | ------------ | --- | ---------- | --- | --- | --- | --- | --- | --- | --- |
dosporeltimeout;considerandosolosus6respuestas
racydeprioridad0/6(0.0%).Enlos9casos,elrecupera-
|     |     |     |     |     |     |     | exitosas, | la media | fue | 5 226.8 | ms  | y la mediana | 4 438.5 |
| --- | --- | --- | --- | --- | --- | --- | --------- | -------- | --- | ------- | --- | ------------ | ------- |
dorFULLTEXTdevolviócincofuentes(tresenEVAL-017)
|     |     |     |     |     |     |     | ms (mín. | 2 060 | ms, | máx. 10 | 053 ms). | Asistente_RAG |     |
| --- | --- | --- | --- | --- | --- | --- | -------- | ----- | --- | ------- | -------- | ------------- | --- |
yhallótodoslosartículosrelevanteseneltop5(Recall@5
|     |     |     |     |     |     |     | consumió | en  | promedio | 2.6 | veces más | tokens | de entra- |
| --- | --- | --- | --- | --- | --- | --- | -------- | --- | -------- | --- | --------- | ------ | --------- |
=1.000;MRR=1.000;Hit@1=100.0%;Hit@5=100.0%;
|     |     |     |     |     |     |     | da que | LLM_Sin_Contexto |     |     | (1 413.67 | frente | a 544.50), |
| --- | --- | --- | --- | --- | --- | --- | ------ | ---------------- | --- | --- | --------- | ------ | ---------- |
Precision@5=0.267).
|     |     |     |     |     |     |     | con tokens | de  | salida | similares | (221.00 | frente | a 217.67). |
| --- | --- | --- | --- | --- | --- | --- | ---------- | --- | ------ | --------- | ------- | ------ | ---------- |
Laconfianzadeclaradafue98.33y92.50sobre100.
Cuadro4
Latenciasytokenspormétodoenlacorridaprincipal
Método Media(ms) Med.(ms) P95(ms) Mín--Máx(ms) Tok.ent.(tot;x¯) Tok.sal.(tot;x¯) Conf.
Asistente_RAG 6614.56 7278 10632 1958--10632 12723;1413.67 1989;221.00 98.33
LLM_Sin_Contexto 23991.33 8278 126988 2060--126988 3267;544.50 1306;217.67 92.50
|     | Recuperacion_KB |     |     | 55.44 | 52  | 86  | 41--86 |     | 0;- |     | 0;- |     | -   |
| --- | --------------- | --- | --- | ----- | --- | --- | ------ | --- | --- | --- | --- | --- | --- |
Figura3.Latenciapormétodoenlacorridaprincipal(escalalogarítmica;n=9pormétodo).
Intervalosdeconfianzaycomparacionespareadas en categoría y servicio = +0.333 (0.111 a 0.667) y en
= +0.222
|           |        |           |                  |                |          |         | prioridad         |     |          | (0.000 | a 0.556); | Asistente_RAG |               |
| --------- | ------ | --------- | ---------------- | -------------- | -------- | ------- | ----------------- | --- | -------- | ------ | --------- | ------------- | ------------- |
| Con       | n = 9, | el éxito  | de Asistente_RAG |                | presentó | un      |                   |     |          |        |           |               |               |
|           |        |           |                  |                |          |         | − Recuperacion_KB |     |          | =      | 0.000 en  | categoría,    | servicio      |
| intervalo | de     | confianza | al 95%           | de 70.1–100.0% |          | y el de |                   |     |          |        |           |               |               |
|           |        |           |                  |                |          |         | y recuperación,   |     | y +0.222 | (0.000 | a         | 0.556)        | en prioridad; |
LLM_Sin_Contextode35.4–87.9%(Tabla5).Lascompa-
LLM_Sin_Contexto−Recuperacion_KBencategoría
racionespareadasporcaso(diferenciaA−B,IC95boots- yservicio=−0.333(−0.667a−0.111).
trap)indicaron:Asistente_RAG−LLM_Sin_Contexto
Cuadro5
Intervalosdeconfianzaal95%enlacorridaprincipal(Wilsonparaproporciones;bootstrappercentilpara
medias)
|     |     | Método |     | ÉxitoIC95 |     | Acc.cat.IC95 | Acc.prio.IC95 |     | P@5IC95 |     | R@5IC95 |     |     |
| --- | --- | ------ | --- | --------- | --- | ------------ | ------------- | --- | ------- | --- | ------- | --- | --- |
Asistente_RAG 70.1--100.0% 70.1--100.0% 6.3--54.7% 0.222--0.333 1.000--1.000
|     |     | LLM_Sin_Contexto |     | 35.4--87.9% |     | 35.4--87.9% | 0.0--29.9% |     |     | -   |     | -   |     |
| --- | --- | ---------------- | --- | ----------- | --- | ----------- | ---------- | --- | --- | --- | --- | --- | --- |
Recuperacion_KB 70.1--100.0% 70.1--100.0% 0.0--29.9% 0.222--0.333 1.000--1.000
|     |     |     |     |     |     |     |     |     |     | Rev.Punkuri,2026ISSN:2810-8183 |     |     | 5   |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | ------------------------------ | --- | --- | --- |

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
Corridadeincidenciacongemini-helium 1 HTTP 429 en EVAL-028 (Asistente_RAG). Solo 1/10
ejecucionesdeAsistente_RAGfueronexitosas(10.0%),
| La corrida | con | 10 casos | y gemini-helium |     |     | (30 filas) re- |     |     |     |
| ---------- | --- | -------- | --------------- | --- | --- | -------------- | --- | --- | --- |
frentea5/10enLLM_Sin_Contexto(50.0%)y10/10en
| gistró 14 | errores: | 7 HTTP | 503, | 6 timeouts |     | de 45 s y |     |     |     |
| --------- | -------- | ------ | ---- | ---------- | --- | --------- | --- | --- | --- |
Recuperacion_KB(100.0%)(Tabla6yFig.4).
Figura4.Erroresregistradosportipoenlasdoscorridasreales.
Cuadro6
Comparacióndelasdoscorridasrealescompletas
| Aspecto |     |     |     | Corridadeincidencia(A) |     |     |     | Corridaprincipal(B) |     |
| ------- | --- | --- | --- | ---------------------- | --- | --- | --- | ------------------- | --- |
RunID u3-formal-reducido-2026-12-21 u3-formal-reducido-flashlite-2026-12-
21
| Casos/Filas |     |     |     | 10(incluyeEVAL-028)/30 |     |     |     | 9(sinEVAL-028)/27 |     |
| ----------- | --- | --- | --- | ---------------------- | --- | --- | --- | ----------------- | --- |
Modelo/Respaldo gemini-helium/gemini-helium gemini-3.5-flash-lite/gemini-3.5-flash
| Timeout           |     |     |     | 45s                        |     |     |     | 120s                |     |
| ----------------- | --- | --- | --- | -------------------------- | --- | --- | --- | ------------------- | --- |
| Exitosas/Errores  |     |     |     | 16/14                      |     |     |     | 24/3                |     |
| Éxito(RAG/LLM/KB) |     |     |     | 10.0%/50.0%/100.0%         |     |     |     | 100.0%/66.7%/100.0% |     |
| Erroresportipo    |     |     |     | 7HTTP503,6timeout,1HTTP429 |     |     |     | 2HTTP503,1timeout   |     |
Acc.servicio(RAG/LLM/KB) 10.0%/50.0%/100.0% 100.0%/66.7%/100.0%
MacroF1cat.(RAG/LLM/KB) 11.1%/44.4%/100.0% 100.0%/72.2%/100.0%
| Validaciónrag:validar  |     |     |     | 6/6OK   |     |     |     | 6/6OK   |     |
| ---------------------- | --- | --- | --- | ------- | --- | --- | --- | ------- | --- |
| Cuadernillociegohumano |     |     |     | 16ítems |     |     |     | 24ítems |     |
DISCUSIÓN las respuestas completas, ambos clasificaron servicio y
categoríacon100.0%deacierto(6/6enelLLMsincontex-
Ejecución,erroresyvalidezinterna to).Ladiferenciaagregada(100.0%frentea66.7%)pro-
vinoexclusivamentedefallosexternosdelproveedoren
| La validación |     | estricta | (6/6 | OK) confirma |     | la integri- |     |     |     |
| ------------- | --- | -------- | ---- | ------------ | --- | ----------- | --- | --- | --- |
tresllamadasdelmétodosincontexto.Porlotanto,no
dad de los registros experimentales, aunque la pre- esposibleafirmarsuperioridaddeclasificacióndelRAG
| sencia de | errores | externos |     | (HTTP 503 | y   | timeout) en |     |     |     |
| --------- | ------- | -------- | --- | --------- | --- | ----------- | --- | --- | --- |
sobreelLLMsincontextoenestedataset.Labajaaccu-
LLM_Sin_Contextoafectólacomparabilidaddirectade
racydeprioridad(22.2%enAsistente_RAG;0.0%enlos
lastasasagregadas.
demás)evidenciaquelaprioridadnoseinfierebienúni-
camentedeltextodelticketconlaescaladelcatálogo.
Clasificación,tasadeéxitoyrecuperacióndecono-
cimiento
Latencia,tokensyconfianza
ElresultadomássólidoesquelarecuperaciónFULLTEXT
Recuperacion_KBresultómásdecienvecesmásrápida
| sobre el | corpus | de 18 | artículos | halló | siempre | el artícu- |     |     |     |
| -------- | ------ | ----- | --------- | ----- | ------- | ---------- | --- | --- | --- |
(52msdemediana)ysinconsumodetokensnidepen-
lorelevanteenlaprimeraposición(R@5=1.000;MRR=
denciadeAPI,porloquefuncionacomorespaldoope-
| 1.000; Hit@1 | =   | 100.0%), | lo cual | responde | al  | diseño léxi- |     |     |     |
| ------------ | --- | -------- | ------- | -------- | --- | ------------ | --- | --- | --- |
rativoinmediato.Encontraste,Asistente_RAGduplicó
codelcorpusylapriorizaciónporservicio.LabajaPreci-
concreceselconsumodetokensdeentradarespectoa
sion@5(0.267)obedecealdenominadorfijode5cuando
|              |     |       |           |            |     |              | LLM_Sin_Contexto. | Asimismo, | la confianza autoinfor- |
| ------------ | --- | ----- | --------- | ---------- | --- | ------------ | ----------------- | --------- | ----------------------- |
| existen solo | uno | o dos | artículos | relevantes |     | (12 aciertos |                   |           |                         |
mada(98.33/100y92.50/100)semantuvoelevadainclu-
en45posiciones).
soanteerroresdeprioridad,demostrandoquenoestá
LacomparacióndeclasificaciónentreAsistente_RAGy calibradaynodebeemplearseaisladacomocriteriode
| LLM_Sin_Contextodebeinterpretarseconcautela:en |     |     |     |     |     |     | calidad. |     |     |
| ---------------------------------------------- | --- | --- | --- | --- | --- | --- | -------- | --- | --- |
Rev.Punkuri,2026ISSN:2810-8183 6

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
Intervalosdeconfianzaycomparacionespareadas cacionesDistribuidasIdelaEscuelaProfesionaldeSiste-
maseInformáticadelaUniversidadNacionaldelSanta,
Laamplituddelosintervalosdeconfianzaal95%refle-
porsuorientaciónacadémica,retroalimentacióntécnica
| ja la limitación | del | tamaño | muestral | (n  | = 9). | Aunque |     |     |     |     |     |     |
| ---------------- | --- | ------ | -------- | --- | ----- | ------ | --- | --- | --- | --- | --- | --- |
yacompañamientoduranteeldesarrolloylavalidación
lasdiferenciaspareadasfavorecieronnuméricamentea
experimentaldelproyectoHelpDeskRAG.
| Asistente_RAG | sobre | LLM_Sin_Contexto |     |     | en  | catego- |     |     |     |     |     |     |
| ------------- | ----- | ---------------- | --- | --- | --- | ------- | --- | --- | --- | --- | --- | --- |
ríayservicio(+0.333),dichomargenestáexplicadopor
lastresllamadasfallidasdelproveedorynoporerrores CONTRIBUCIÓNDELOSAUTORES
derazonamientodelmodelobase.
OlortigueGil,SanderSleyther:Desarrollocompletode
laaplicaciónenLaravel,gestióndeclaveseintegración
Corridadeincidenciacongemini-helium
conlaAPIdeGemini;programacióndeloscomandosde
Lacorridacongemini-helium(14/30errores)confirma experimento,validaciónyanálisisestadísticoenPHP;re-
queladisponibilidaddelproveedoresunfactoropera- visión de reproducibilidad y edición final en LaTeX. Flo-
tivo crítico. Por diseño ético y de seguridad, el asisten- res Vásquez, Walter Jeanpierre: Definición del proble-
tenomodificaticketsautomáticamente:unSupervisoro maydiseñodelexperimentocomparativo;coordinación
delgrupo;redacciónyrevisióndelartículo.PradoRímac,
Administradordeberevisaryaplicarlassugerenciasme-
dianteunaacciónauditada.Comolimitacionesprincipa- DastinJoel:Creaciónylimpiezadeldatasetsintético;eje-
lesdestacaneltamañomuestralreducido(n=9),lafalta cución de las corridas experimentales y recolección de
dealeatorizacióndelordendeejecución,laausenciade evidencias. Chávez Huingo, Luis Angel: Diseño de las
pruebasconpromptciego;análisisdemétricasyelabo-
evaluaciónhumanarealenesteavance,elcaráctersinté-
ticodelcorpusenespañolyladependenciadelacuota racióndetablasygráficos.SalinasPinedo,CarlosYam-
gratuitade20solicitudesdiariaspormodelo. pier:Preparacióndelabasededatosdeevaluación;ve-
rificacióndeintegridaddelosarchivosderesultados;re-
daccióndelborradorinicial.
CONCLUSIONES
Elexperimentoconfirmaqueesposibleejecutar,validar DECLARACIONES
| y reproducir | una | comparación | de  | métodos | RAG | en un |     |     |     |     |     |     |
| ------------ | --- | ----------- | --- | ------- | --- | ----- | --- | --- | --- | --- | --- | --- |
sistemaoperativodehelpdeskbajorestriccionesreales Conflicto de intereses: Los autores declaran que no
decuota,seguridadytrazabilidad.LarecuperaciónFULL- existe ningún conflicto de intereses de índole financie-
TEXTacopladaalflujooperativofueestable,determinista ra,académica,personalniinstitucionalquepuedainfluir
yprecisaeneltop1(MRR=1.000;R@5=1.000;mediana en los resultados, la interpretación o la publicación de
de52ms),yelasistenteRAGcompletóel100.0%desus este estudio. Consideraciones éticas: Todos los datos
ejecucionesenlacorridaprincipalconrespuestasfunda- empleados fueron sintéticos o de demostración; no se
|     |     |     |     |     |     |     | utilizaron datos | personales |     | reales | ni información | insti- |
| --- | --- | --- | --- | --- | --- | --- | ---------------- | ---------- | --- | ------ | -------------- | ------ |
mentadasenfuentesverificables.
|     |     |     |     |     |     |     | tucional sensible. |     | Financiamiento: |     | Investigación | auto- |
| --- | --- | --- | --- | --- | --- | --- | ------------------ | --- | --------------- | --- | ------------- | ----- |
Conn = 9yunsolomodeloefectivo,noesposibleatri-
|     |     |     |     |     |     |     | financiada | por los | autores | en el | marco de | las activida- |
| --- | --- | --- | --- | --- | --- | --- | ---------- | ------- | ------- | ----- | -------- | ------------- |
buiralRAGunasuperioridaddeclasificaciónsobreelLLM
|     |     |     |     |     |     |     | des académicas | de  | la Universidad |     | Nacional | del Santa. |
| --- | --- | --- | --- | --- | --- | --- | -------------- | --- | -------------- | --- | -------- | ---------- |
sincontexto:enlasrespuestasválidasambosacertaron
|     |     |     |     |     |     |     | Disponibilidad | de  | datos | y código: | El dataset | sintéti- |
| --- | --- | --- | --- | --- | --- | --- | -------------- | --- | ----- | --------- | ---------- | -------- |
servicioycategoría,yladiferenciaagregadaprovinode
|     |     |     |     |     |     |     | co (corpus_v1.json, |     | casos_v1.json), |     | el  | código y los |
| --- | --- | --- | --- | --- | --- | --- | ------------------- | --- | --------------- | --- | --- | ------------ |
fallosexternosdelproveedor.Laasignacióndeprioridad
scriptsdeanálisisresidenenelrepositoriolocaldelpro-
(22.2%enRAG;0.0%enlosdemás)ylaevaluacióndela
yecto(06_Investigacion/resultados/).Usodeinte-
calidadtextualmediantejueceshumanosrealesperma-
ligenciaartificial:LaaplicaciónutilizalaAPIdeGoogle
| necen como | retos | abiertos | para futuras |     | iteraciones | del |     |     |     |     |     |     |
| ---------- | ----- | -------- | ------------ | --- | ----------- | --- | --- | --- | --- | --- | --- | --- |
Geminicomoproveedordegeneracióndelenguajeydu-
sistema.
|     |     |     |     |     |     |     | rante el desarrollo |     | se emplearon |     | asistentes | de progra- |
| --- | --- | --- | --- | --- | --- | --- | ------------------- | --- | ------------ | --- | ---------- | ---------- |
macióncomoapoyodeediciónyrevisión;eldiseñoex-
AGRADECIMIENTOS perimental,laejecución,lavalidaciónylasconclusiones
sonresponsabilidaddelosautores.
| Los autores | expresan  |       | su agradecimiento |     | al    | docente  |     |     |                                |     |     |     |
| ----------- | --------- | ----- | ----------------- | --- | ----- | -------- | --- | --- | ------------------------------ | --- | --- | --- |
| Johan Max   | Alexander | López | Heredia,          | del | curso | de Apli- |     |     |                                |     |     |     |
|             |           |       |                   |     |       |          |     |     | Rev.Punkuri,2026ISSN:2810-8183 |     |     | 7   |

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
REFERENCIASBIBLIOGRÁFICAS knowledge-intensiveNLPtasks.EnAdvancesinNeural
InformationProcessingSystems(Vol.33,pp.9459–9474).
Efron,B.,&Tibshirani,R.J.(1993).Anintroductiontothe
Manning,C.D.,Raghavan,P.,&Schütze,H.(2008).Introduction
bootstrap.Chapman&Hall.
toinformationretrieval.CambridgeUniversityPress.
Es,S.,James,J.,Espinosa-Anke,L.,&Schockaert,S.(2023).
OWASPFoundation.(2021).OWASPTop10:2021.Disponibleen:
RAGAS:Automatedevaluationofretrievalaugmented
https://owasp.org/Top10/
generation.arXivpreprintarXiv:2309.15217.
https://doi.org/10.48550/arXiv.2309.15217 Pineau,J.,Vincent-Lamarre,P.,Sinha,K.,Larivière,V.,
Beygelzimer,A.,d’Alché-Buc,F.,Fox,E.,&Larochelle,H.
Gao,Y.,Xiong,Y.,Gao,X.,Jia,K.,Pan,J.,Bi,Y.,Dai,Y.,Sun,J.,
(2021).Improvingreproducibilityinmachinelearning
Wang,M.,&Wang,H.(2023).Retrieval-augmented
research(AreportfromtheNeurIPS2019Reproducibility
generationforlargelanguagemodels:Asurvey.arXiv
Program).JournalofMachineLearningResearch,22(164),
preprintarXiv:2312.10997.
1–20.
https://doi.org/10.48550/arXiv.2312.10997
Vaswani,A.,Shazeer,N.,Parmar,N.,Uszkoreit,J.,Jones,L.,
HelpDeskRAG.(2026a).AsistenteRAG:métodos,recuperación,
Gomez,A.N.,Kaiser,Ł.,&Polosukhin,I.(2017).Attentionis
experimentoyevaluación[Documentotécnico,AvanceU3].
allyouneed.EnAdvancesinNeuralInformationProcessing
UniversidadNacionaldelSanta,Grupo02.
Systems(Vol.30).
HelpDeskRAG.(2026b).Rúbricadeevaluaciónhumanade
Wilson,E.B.(1927).Probableinference,thelawofsuccession,
calidad—ExperimentoRAG(F2.6)[Documentotécnico,
andstatisticalinference.JournaloftheAmericanStatistical
AvanceU3].UniversidadNacionaldelSanta,Grupo02.
Association,22(158),209–212.
Ji,Z.,Lee,N.,Frieske,R.,Yu,T.,Su,D.,Xu,Y.,Ishii,E.,Bang,Y.J., https://doi.org/10.1080/01621459.1927.10502953
Madotto,A.,&Fung,P.(2023).Surveyofhallucinationin
Zheng,L.,Chiang,W.-L.,Sheng,Y.,Zhuang,S.,Wu,Z.,Zhuang,
naturallanguagegeneration.ACMComputingSurveys,
Y.,Lin,Z.,Li,Z.,Li,D.,Xing,E.P.,Zhang,H.,González,J.E.,&
55(12),1–38.https://doi.org/10.1145/3571730
Stoica,I.(2023).JudgingLLM-as-a-judgewithMT-Bench
Lewis,P.,Perez,E.,Piktus,A.,Petroni,F.,Karpukhin,V.,Goyal, andChatbotArena.EnAdvancesinNeuralInformation
N.,Küttler,H.,Lewis,M.,Yih,W.,Rocktäschel,T.,Riedel,S.,& ProcessingSystems(Vol.36).
Kiela,D.(2020).Retrieval-augmentedgenerationfor
Rev.Punkuri,2026ISSN:2810-8183 8

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
ANEXOS
AnexoA.Comandosdereproducción
cd GRUPO_02\Avance_U3
1
| 2 # 1. Preparar    | base de                  | evaluacion |                  |     |     |     |
| ------------------ | ------------------------ | ---------- | ---------------- | --- | --- | --- |
| 3 $env:DB_DATABASE | = 'helpdesk_rag_eval_db' |            |                  |     |     |     |
| php artisan        | migrate:fresh            | --seed     | --no-interaction |     |     |     |
4
| 5 php artisan | db:seed | --class=EvaluacionRagSeeder |     |     | --no-interaction |     |
| ------------- | ------- | --------------------------- | --- | --- | ---------------- | --- |
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "DELETE FROM helpdesk_rag_eval_db.base_conocimiento WHERE codigo_articulo
6
NOT LIKE 'KB-EVAL-%'; DELETE FROM helpdesk_rag_eval_db.asistente_rag_evaluaciones;"
7
| # 2. Corrida | principal | (requiere | GEMINI_API_KEY |     | en .env | local) |
| ------------ | --------- | --------- | -------------- | --- | ------- | ------ |
8
| 9 $env:GEMINI_MODEL        | =   | 'gemini-3.5-flash-lite' |                    |     |     |     |
| -------------------------- | --- | ----------------------- | ------------------ | --- | --- | --- |
| $env:GEMINI_MODEL_FALLBACK |     | =                       | 'gemini-3.5-flash' |     |     |     |
10
| 11 $env:GEMINI_TIMEOUT |     | = '120' |     |     |     |     |
| ---------------------- | --- | ------- | --- | --- | --- | --- |
12 php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB `
13 --casos=EVAL-001,EVAL-003,EVAL-007,EVAL-009,EVAL-012,EVAL-015,EVAL-017,EVAL-025,EVAL-030 `
| 14 --intentos=1 | --espera-ms=0 | --pausa-ms=2500 |     | --repeticiones=1 |     | `   |
| --------------- | ------------- | --------------- | --- | ---------------- | --- | --- |
--run-id=u3-formal-reducido-flashlite-2026-12-21
15
16
| 17 # 3. Metricas, | validacion, | intervalos | y   | cuadernillo | ciego |     |
| ----------------- | ----------- | ---------- | --- | ----------- | ----- | --- |
18 $run = 'storage\app\private\experimentos\rag\u3-formal-reducido-flashlite-2026-12-21'
| 19 php artisan | rag:metrics | "$run\resultados.json" |     |            |     |           |
| -------------- | ----------- | ---------------------- | --- | ---------- | --- | --------- |
| php artisan    | rag:validar | "$run\resultados.json" |     | --estricto |     | --guardar |
20
21 php 06_Investigacion\resultados\calcular_intervalos.php "$run\resultados.json"
22 php artisan rag:evaluacion-humana exportar --resultados="$run\resultados.json"
| 23 php artisan                                        | rag:reproducibilidad |     | --resultados="$run\resultados.json" |     |     |     |
| ----------------------------------------------------- | -------------------- | --- | ----------------------------------- | --- | --- | --- |
| 24 python 06_Investigacion\figuras\generar_figuras.py |                      |     |                                     |     |     |     |
AnexoB.Correspondenciadecasosdelacorridaprincipal
Cuadro7
Casosdeevaluacióndelacorridaprincipal
Caso Servicio Categoríaesperada Prioridad Dificultad Artículosrelevantes
EVAL-001 SistemasInstitucionales AccesoyCredencialesIncorrectas Alta fácil KB-EVAL-001
EVAL-003 SistemasInstitucionales AccesoyCredencialesIncorrectas Alta difícil KB-EVAL-001
EVAL-007 CuentasdeUsuarioyCorreo SincronizaciónyBloqueodeCorreo Alta fácil KB-EVAL-005
EVAL-009 CuentasdeUsuarioyCorreo SincronizaciónyBloqueodeCorreo Baja media KB-EVAL-004
EVAL-012 RedesyConectividad CaídadeConectividad/SinInternet Alta fácil KB-EVAL-008
EVAL-015 RedesyConectividad CaídadeConectividad/SinInternet Crítica difícil KB-EVAL-007,KB-EVAL-009
EVAL-017 EquiposInformáticos FalladeHardware/NoEnciende Media fácil KB-EVAL-011
EVAL-025 SoftwareyLicencias InstalaciónoErrordeSoftware Alta difícil KB-EVAL-013,KB-EVAL-014
EVAL-030 ImpresorasyPeriféricos AtascooDesconfiguracióndeImpresora Crítica difícil KB-EVAL-017,KB-EVAL-016
Rev.Punkuri,2026ISSN:2810-8183 9

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
AnexoC.Resultadosporfiladelacorridaprincipal
Cuadro8
Resultadosdetalladosporcasoymétodoenlacorridaprincipal
Caso Método Estado Lat.(ms) Servicio Categoría Prio. Fuentes(orden)
EVAL-001 Asistente_RAG exitosa 1958 SistemasInstitucionales AccesoyCredencialesIncorrectas Media 001,003,002,005,011
EVAL-001 LLM_Sin_Contexto error 38432 - - - -
EVAL-001 Recuperacion_KB exitosa 67 SistemasInstitucionales AccesoyCredencialesIncorrectas - 001,003,002,005,011
EVAL-003 Asistente_RAG exitosa 10239 SistemasInstitucionales AccesoyCredencialesIncorrectas Media 003,001,002,015,006
EVAL-003 LLM_Sin_Contexto exitosa 2093 SistemasInstitucionales AccesoyCredencialesIncorrectas Media -
EVAL-003 Recuperacion_KB exitosa 62 SistemasInstitucionales AccesoyCredencialesIncorrectas - 003,001,002,015,006
EVAL-007 Asistente_RAG exitosa 9805 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- Media 005,004,006,017,003
rreo
EVAL-007 LLM_Sin_Contexto exitosa 6524 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- Media -
rreo
EVAL-007 Recuperacion_KB exitosa 41 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- - 005,004,006,017,003
rreo
EVAL-009 Asistente_RAG exitosa 7278 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- Media 004,006,005,003,012
rreo
EVAL-009 LLM_Sin_Contexto exitosa 8278 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- Media -
rreo
EVAL-009 Recuperacion_KB exitosa 45 CuentasdeUsuarioyCorreo Sincronización y Bloqueo de Co- - 004,006,005,003,012
rreo
EVAL-012 Asistente_RAG exitosa 2589 RedesyConectividad CaídadeConectividad/SinInter- Alta 008,007,009,017,012
net
EVAL-012 LLM_Sin_Contexto exitosa 2353 RedesyConectividad CaídadeConectividad/SinInter- Media -
net
EVAL-012 Recuperacion_KB exitosa 45 RedesyConectividad CaídadeConectividad/SinInter- - 008,007,009,017,012
net
EVAL-015 Asistente_RAG exitosa 7769 RedesyConectividad CaídadeConectividad/SinInter- Crítica 008,007,009,017,010
net
EVAL-015 LLM_Sin_Contexto error 19141 - - - -
EVAL-015 Recuperacion_KB exitosa 44 RedesyConectividad CaídadeConectividad/SinInter- - 008,007,009,010
net
EVAL-017 Asistente_RAG exitosa 2000 EquiposInformáticos FalladeHardware/NoEnciende Alta 011,012,010
EVAL-017 LLM_Sin_Contexto error 126988 - - - -
EVAL-017 Recuperacion_KB exitosa 86 EquiposInformáticos FalladeHardware/NoEnciende - 011,012,010
EVAL-025 Asistente_RAG exitosa 10632 SoftwareyLicencias InstalaciónoErrordeSoftware Media 015,013,014,009,010
EVAL-025 LLM_Sin_Contexto exitosa 10053 SoftwareyLicencias InstalaciónoErrordeSoftware Media -
EVAL-025 Recuperacion_KB exitosa 52 SoftwareyLicencias InstalaciónoErrordeSoftware - 015,013,014,009,010
EVAL-030 Asistente_RAG exitosa 7261 ImpresorasyPeriféricos AtascooDesconfiguracióndeIm- Alta 017,018,016,007,012
presora
EVAL-030 LLM_Sin_Contexto exitosa 2060 ImpresorasyPeriféricos AtascooDesconfiguracióndeIm- Alta -
presora
EVAL-030 Recuperacion_KB exitosa 57 ImpresorasyPeriféricos AtascooDesconfiguracióndeIm- - 017,018,016,007,012
presora
Rev.Punkuri,2026ISSN:2810-8183 10

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
AnexoD.Scriptdeanálisisestadístico(calcular_intervalos.php)
1 <?php
2 declare(strict_types=1);
3
4 $autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
5 if (! is_file($autoload)) {
6 fwrite(STDERR, "No se encontro vendor/autoload.php\n");
7 exit(1);
8 }
9 require $autoload;
10
11 use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;
12
13 $rutaResultados = $argv[1] ?? null;
14 if ($rutaResultados === null || ! is_file($rutaResultados)) {
15 fwrite(STDERR, "Debe indicar la ruta de resultados.json (archivo existente).\n");
16 exit(1);
17 }
18
19 $directorio = dirname($rutaResultados);
20 $rutaMetricas = $argv[2] ?? $directorio.'/metricas.json';
21 $manifest = json_decode((string) file_get_contents($rutaResultados), true, 512, JSON_THROW_ON_ERROR);
22 $metricas = is_file($rutaMetricas)
23 ? json_decode((string) file_get_contents($rutaMetricas), true, 512, JSON_THROW_ON_ERROR)
24 : null;
25
26 $filas = $manifest['resultados'] ?? [];
27 if (! is_array($filas) || $filas === []) {
28 fwrite(STDERR, "resultados.json no contiene filas.\n");
29 exit(1);
30 }
31
32 const Z95 = 1.959963984540054;
33 const BOOTSTRAP_REPETICIONES = 10000;
34 const BOOTSTRAP_SEMILLA = 20261221;
35
36 function normalizar(mixed $valor): ?string {
37 if (! is_string($valor)) return null;
38 $texto = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);
39 return $texto === '' ? null : mb_strtolower($texto);
40 }
41
42 function wilson(int $aciertos, int $total): array {
43 if ($total <= 0) {
44 return ['estimacion' => 0.0, 'ic95_inferior' => 0.0, 'ic95_superior' => 0.0];
45 }
46 $p = $aciertos / $total;
47 $z2 = Z95 * Z95;
48 $denominador = 1 + $z2 / $total;
49 $centro = ($p + $z2 / (2 * $total)) / $denominador;
50 $margen = Z95 * sqrt(($p * (1 - $p) + $z2 / (4 * $total)) / $total) / $denominador;
51 return [
52 'estimacion' => round($p, 4),
53 'ic95_inferior' => round(max(0.0, $centro - $margen), 4),
54 'ic95_superior' => round(min(1.0, $centro + $margen), 4),
55 ];
56 }
57
58 function media(array $valores): float {
59 return $valores === [] ? 0.0 : array_sum($valores) / count($valores);
60 }
61
62 function bootstrapMedia(array $valoresA, ?array $valoresB = null): array {
63 $n = count($valoresA);
64 if ($n === 0 || ($valoresB !== null && count($valoresB) !== $n)) {
65 return ['estimacion' => 0.0, 'ic95_inferior' => 0.0, 'ic95_superior' => 0.0];
66 }
67 $estimacion = $valoresB === null ? media($valoresA) : media($valoresA) - media($valoresB);
68 mt_srand(BOOTSTRAP_SEMILLA);
69 $muestras = [];
70 for ($r = 0; $r < BOOTSTRAP_REPETICIONES; $r++) {
71 $sumaA = 0.0;
72 $sumaB = 0.0;
73 for ($i = 0; $i < $n; $i++) {
74 $indice = mt_rand(0, $n - 1);
75 $sumaA += $valoresA[$indice];
76 if ($valoresB !== null) $sumaB += $valoresB[$indice];
77 }
78 $muestras[] = $valoresB === null ? $sumaA / $n : ($sumaA - $sumaB) / $n;
79 }
80 sort($muestras, SORT_NUMERIC);
81 $inferior = $muestras[(int) floor(0.025 * (BOOTSTRAP_REPETICIONES - 1))];
82 $superior = $muestras[(int) ceil(0.975 * (BOOTSTRAP_REPETICIONES - 1))];
83 return [
84 'estimacion' => round($estimacion, 4),
85 'ic95_inferior' => round($inferior, 4),
86 'ic95_superior' => round($superior, 4),
87 ];
Rev.Punkuri,2026ISSN:2810-8183 11

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
88 }
89
90 function indicadoresPorCaso(array $filas): array {
91 $porCaso = [];
92 foreach ($filas as $fila) {
93 $caso = (string) ($fila['caso_id'] ?? '');
94 $exitosa = ($fila['estado'] ?? null) === 'exitosa';
95 $metodo = (string) ($fila['metodo'] ?? '');
96 $servicioEsperado = (string) ($fila['servicio_esperado'] ?? '');
97 $nombreServicio = DatasetEvaluacionRag::SERVICIOS[$servicioEsperado] ?? $servicioEsperado;
98 $categoriaEsperada = (string) ($fila['categoria_esperada'] ?? '');
99 $prioridadEsperada = (string) ($fila['prioridad_esperada'] ?? '');
100
101 $okServicio = $exitosa && normalizar($fila['servicio_sugerido'] ?? null) === normalizar($nombreServicio);
102 $okCategoria = $exitosa && normalizar($fila['categoria_sugerida'] ?? null) === normalizar($categoriaEsperada);
103 $okPrioridad = $exitosa && normalizar($fila['prioridad_sugerida'] ?? null) === normalizar($prioridadEsperada);
104
105 $aplicaRecuperacion = in_array($metodo, ['Asistente_RAG', 'Recuperacion_KB'], true);
106 $fuentes = array_values(array_filter((array) ($fila['fuentes'] ?? []), 'is_string'));
107 $relevantes = array_values(array_filter((array) ($fila['articulos_relevantes'] ?? []), 'is_string'));
108 $top = array_slice($fuentes, 0, 5);
109 $aciertos = array_values(array_intersect($top, $relevantes));
110
111 $p5 = $r5 = $mrr = $hit1 = $hit5 = null;
112 if ($aplicaRecuperacion) {
113 $p5 = count($aciertos) / 5;
114 $r5 = count($relevantes) > 0 ? count($aciertos) / count($relevantes) : 0.0;
115 $mrr = $hit1 = $hit5 = 0.0;
116 foreach ($top as $indice => $codigo) {
117 if (in_array($codigo, $relevantes, true)) {
118 $rango = $indice + 1;
119 $mrr = 1 / $rango;
120 $hit5 = 1.0;
121 $hit1 = $rango === 1 ? 1.0 : 0.0;
122 break;
123 }
124 }
125 }
126 $porCaso[$caso] = [
127 'metodo' => $metodo,
128 'exitosa' => $exitosa ? 1 : 0,
129 'acierto_servicio' => $okServicio ? 1 : 0,
130 'acierto_categoria' => $okCategoria ? 1 : 0,
131 'acierto_prioridad' => $okPrioridad ? 1 : 0,
132 'aplica_recuperacion' => $aplicaRecuperacion,
133 'precision_at_5' => $p5,
134 'recall_at_5' => $r5,
135 'mrr' => $mrr,
136 'hit_at_1' => $hit1,
137 'hit_at_5' => $hit5,
138 'latencia_ms' => (float) ($fila['tiempo_procesamiento_ms'] ?? 0),
139 ];
140 }
141 return $porCaso;
142 }
143
144 $porMetodoFilas = [];
145 foreach ($filas as $fila) {
146 if (! is_array($fila) || ! is_string($fila['metodo'] ?? null)) {
147 fwrite(STDERR, "Cada fila debe incluir metodo.\n");
148 exit(1);
149 }
150 $porMetodoFilas[$fila['metodo']][] = $fila;
151 }
152
153 $resumen = [];
154 foreach ($porMetodoFilas as $metodo => $filasMetodo) {
155 $casos = indicadoresPorCaso($filasMetodo);
156 $total = count($casos);
157 $conteos = ['exitosa' => 0, 'acierto_servicio' => 0, 'acierto_categoria' => 0, 'acierto_prioridad' => 0, 'hit_at_1'
=> 0, 'hit_at_5' => 0];
158 $medias = ['precision_at_5' => [], 'recall_at_5' => [], 'mrr' => [], 'latencia_ms' => []];
159 $aplicaRecuperacion = false;
160
161 foreach ($casos as $caso) {
162 foreach ($conteos as $clave => $valor) $conteos[$clave] += (int) $caso[$clave];
163 foreach ($medias as $clave => $valores) {
164 if ($caso[$clave] !== null) $medias[$clave][] = (float) $caso[$clave];
165 }
166 if ($caso['aplica_recuperacion']) $aplicaRecuperacion = true;
167 }
168
169 $metricasMetodo = [
170 'n' => $total,
171 'tasa_exito' => wilson($conteos['exitosa'], $total),
172 'accuracy_servicio' => wilson($conteos['acierto_servicio'], $total),
173 'accuracy_categoria' => wilson($conteos['acierto_categoria'], $total),
174 'accuracy_prioridad' => wilson($conteos['acierto_prioridad'], $total),
175 ];
Rev.Punkuri,2026ISSN:2810-8183 12

ASISTENTERAGENLAGESTIÓNDETICKETSDESOPORTETI-OLORTIGUE,S.yotros.
176 if ($aplicaRecuperacion) {
177 $metricasMetodo['precision_at_5_media_bootstrap'] = bootstrapMedia($medias['precision_at_5']);
178 $metricasMetodo['recall_at_5_media_bootstrap'] = bootstrapMedia($medias['recall_at_5']);
179 $metricasMetodo['mrr_media_bootstrap'] = bootstrapMedia($medias['mrr']);
180 $metricasMetodo['hit_at_1'] = wilson($conteos['hit_at_1'], $total);
181 $metricasMetodo['hit_at_5'] = wilson($conteos['hit_at_5'], $total);
182 }
183
184 $latencia = $medias['latencia_ms'];
185 sort($latencia, SORT_NUMERIC);
186 $nLat = count($latencia);
187 $metricasMetodo['latencia_ms'] = [
188 'n' => $nLat,
189 'media' => round(media($latencia), 2),
190 'mediana' => $nLat > 0 ? round($nLat % 2 === 1 ? $latencia[intdiv($nLat, 2)] : ($latencia[intdiv($nLat, 2) - 1] +
$latencia[intdiv($nLat, 2)]) / 2, 2) : 0.0,
191 'min' => $nLat > 0 ? $latencia[0] : 0.0,
192 'max' => $nLat > 0 ? $latencia[$nLat - 1] : 0.0,
193 ];
194 $resumen[$metodo] = ['indicadores_por_caso' => $casos, 'resumen' => $metricasMetodo];
195 }
196
197 $comparaciones = [];
198 $pares = [
199 ['Asistente_RAG', 'LLM_Sin_Contexto'],
200 ['Asistente_RAG', 'Recuperacion_KB'],
201 ['LLM_Sin_Contexto', 'Recuperacion_KB'],
202 ];
203 foreach ($pares as [$metodoA, $metodoB]) {
204 if (! isset($resumen[$metodoA], $resumen[$metodoB])) continue;
205 $casosA = $resumen[$metodoA]['indicadores_por_caso'];
206 $casosB = $resumen[$metodoB]['indicadores_por_caso'];
207 $casosComunes = array_values(array_intersect(array_keys($casosA), array_keys($casosB)));
208 sort($casosComunes, SORT_STRING);
209 foreach (['acierto_categoria', 'acierto_servicio', 'acierto_prioridad', 'precision_at_5', 'recall_at_5', 'mrr'] as
$clave) {
210 $a = $b = [];
211 foreach ($casosComunes as $caso) {
212 if ($casosA[$caso][$clave] === null || $casosB[$caso][$clave] === null) continue 2;
213 $a[] = (float) $casosA[$caso][$clave];
214 $b[] = (float) $casosB[$caso][$clave];
215 }
216 $comparaciones[] = ['metodo_a' => $metodoA, 'metodo_b' => $metodoB, 'metrica' => $clave, 'n_pares' => count($a), '
diferencia_a_menos_b' => bootstrapMedia($a, $b)];
217 }
218 }
219
220 $salida = [
221 'run_id' => $manifest['run_id'] ?? null,
222 'archivo_fuente' => $rutaResultados,
223 'dataset' => $manifest['dataset'] ?? [],
224 'configuracion' => $manifest['configuracion'] ?? [],
225 'resumen_por_metodo' => array_map(fn (array $item): array => $item['resumen'], $resumen),
226 'comparaciones_pareadas' => $comparaciones,
227 ];
228 $rutaJson = $directorio.'/intervalos.json';
229 file_put_contents($rutaJson, json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
| JSON_THROW_ON_ERROR)."\n");
230 echo "Generado: {$rutaJson}\n";
Rev.Punkuri,2026ISSN:2810-8183 13