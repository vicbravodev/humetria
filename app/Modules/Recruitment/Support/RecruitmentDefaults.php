<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;

/**
 * What a company starts recruiting with, before it changes anything: the periods of its candidates' data, the catalogs of
 * reasons and sources, the «Estándar» pipeline, the texts of its emails, its privacy notice and the fixed statement of
 * non-discrimination. Written once, the first time the company opens the module (EnsureRecruitmentDefaults).
 */
final class RecruitmentDefaults
{
    /** The columns of recruitment_settings that are plain values. */
    public const array SETTINGS = [
        'retention_months' => 6, // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem
        'talent_pool_months' => 24, // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem
        'block_days' => 30, // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem
        'rejection_delay_hours' => 24, // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem
        'offers_always_need_approval' => false, // @pest-mutate-ignore: FalseToTrue,RemoveArrayItem
        'ai_enabled' => true, // @pest-mutate-ignore: RemoveArrayItem,TrueToFalse
    ];

    public const array REJECTION_REASONS = [
        'No cumple requisitos indispensables', // @pest-mutate-ignore: RemoveArrayItem
        'Experiencia insuficiente', // @pest-mutate-ignore: RemoveArrayItem
        'Expectativa salarial fuera de rango', // @pest-mutate-ignore: RemoveArrayItem
        'Eligió a otra persona', // @pest-mutate-ignore: RemoveArrayItem
        'El candidato no respondió', // @pest-mutate-ignore: RemoveArrayItem
        'No se presentó a la entrevista', // @pest-mutate-ignore: RemoveArrayItem
        'El candidato declinó', // @pest-mutate-ignore: RemoveArrayItem
        'Vacante cancelada', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public const array SOURCES = [
        'Página de empleos', // @pest-mutate-ignore: RemoveArrayItem
        'Recomendación de empleado', // @pest-mutate-ignore: RemoveArrayItem
        'OCC Mundial', // @pest-mutate-ignore: RemoveArrayItem
        'Computrabajo', // @pest-mutate-ignore: RemoveArrayItem
        'Indeed', // @pest-mutate-ignore: RemoveArrayItem
        'LinkedIn', // @pest-mutate-ignore: RemoveArrayItem
        'Redes sociales', // @pest-mutate-ignore: RemoveArrayItem
        'Bolsa de universidad', // @pest-mutate-ignore: RemoveArrayItem
        'Candidato interno', // @pest-mutate-ignore: RemoveArrayItem
        'Agencia', // @pest-mutate-ignore: RemoveArrayItem
        'Otra', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** The sources of SOURCES that the platform records on its own, by name. */
    public const array SYSTEM_SOURCES = [
        'Página de empleos' => SystemSource::CareersPage, // @pest-mutate-ignore: RemoveArrayItem
        'Candidato interno' => SystemSource::InternalCandidate, // @pest-mutate-ignore: RemoveArrayItem
    ];

    public const string PIPELINE = 'Estándar';

    /** @var list<array{string, StageType}> */
    public const array STAGES = [
        ['Postulación', StageType::Applied], // @pest-mutate-ignore: RemoveArrayItem
        ['Filtro', StageType::Screening], // @pest-mutate-ignore: RemoveArrayItem
        ['Entrevista con RH', StageType::Interview], // @pest-mutate-ignore: RemoveArrayItem
        ['Entrevista con el área', StageType::Interview], // @pest-mutate-ignore: RemoveArrayItem
        ['Evaluación', StageType::Assessment], // @pest-mutate-ignore: RemoveArrayItem
        ['Oferta', StageType::Offer], // @pest-mutate-ignore: RemoveArrayItem
        ['Contratado', StageType::Hired], // @pest-mutate-ignore: RemoveArrayItem
    ];

    /**
     * What the careers page tells a candidate happens after applying, until the company writes its own (approved design,
     * Task D). The candidate is addressed as «usted».
     *
     * @var list<array{title: string, text: string, time: string}>
     */
    public const array CAREERS_STEPS = [
        ['title' => 'Se postula', 'text' => 'Desde su celular: su CV y unas preguntas del puesto.', 'time' => 'Unos 5 minutos'], // @pest-mutate-ignore: RemoveArrayItem
        ['title' => 'Revisamos su postulación', 'text' => 'Una persona de RH la lee y le responde, sea sí o no.', 'time' => 'En 5 días hábiles o menos'], // @pest-mutate-ignore: RemoveArrayItem
        ['title' => 'Entrevista', 'text' => 'Con RH y con el jefe del área, en el centro de trabajo o por videollamada.', 'time' => 'Unos 45 minutos'], // @pest-mutate-ignore: RemoveArrayItem
        ['title' => 'Oferta e ingreso', 'text' => 'Le enviamos la oferta por escrito. Si acepta, sube sus documentos en línea.', 'time' => 'En la semana siguiente'], // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** Every vacancy ad carries it (R6: LFT art. 3, 133 fr. I and XIV; NMX-R-025). It is fixed: no company removes it. */
    public const string NON_DISCRIMINATION = 'No discriminamos por origen étnico o nacional, género, edad, discapacidad, condición social, ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'condiciones de salud, religión, opiniones, preferencias sexuales, estado civil ni por cualquier otro motivo que atente '
        .'contra la dignidad de las personas. Nunca pedimos certificado de no embarazo ni prueba de VIH para contratar a alguien '
        .'ni para que conserve su empleo.';

    /** The variables an email may carry; any other is refused when it is saved. */
    public const array VARIABLES = ['candidato', 'vacante', 'empresa']; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * The texts each email starts with, to the candidate («usted»).
     *
     * @return array<string, array{subject: string, body: string}>
     */
    public static function emailTemplates(): array
    {
        return [
            EmailTemplate::Received->value => [
                'subject' => 'Recibimos su postulación a {{vacante}}',
                'body' => "Hola, {{candidato}}:\n\nGracias por postularse a {{vacante}} en {{empresa}}. Revisaremos su información y le escribiremos cuando haya novedades.\n\nEn este correo encontrará el enlace para consultar su postulación.",
            ],
            EmailTemplate::StageChanged->value => [
                'subject' => 'Su postulación a {{vacante}} avanzó',
                'body' => "Hola, {{candidato}}:\n\nSu postulación a {{vacante}} en {{empresa}} pasó a la siguiente etapa. Le escribiremos con los siguientes pasos.",
            ],
            EmailTemplate::Interview->value => [
                'subject' => 'Entrevista para {{vacante}}',
                'body' => "Hola, {{candidato}}:\n\nNos gustaría conocerle en una entrevista para {{vacante}} en {{empresa}}. La fecha, el lugar y la invitación para su calendario vienen en este correo.",
            ],
            EmailTemplate::Rejected->value => [
                'subject' => 'Sobre su postulación a {{vacante}}',
                'body' => "Hola, {{candidato}}:\n\nGracias por su interés en {{vacante}} en {{empresa}} y por el tiempo que nos dedicó. En esta ocasión decidimos continuar con otras personas.\n\nLe deseamos mucho éxito.",
            ],
            EmailTemplate::Offer->value => [
                'subject' => 'Oferta para {{vacante}}',
                'body' => "Hola, {{candidato}}:\n\nNos da gusto ofrecerle el puesto de {{vacante}} en {{empresa}}. Puede revisar la oferta y responderla desde el enlace de este correo.",
            ],
            EmailTemplate::TalentPoolRenewal->value => [
                'subject' => '¿Seguimos guardando sus datos?',
                'body' => "Hola, {{candidato}}:\n\nNos permitió conservar sus datos en la bolsa de talento de {{empresa}} y ese permiso vence pronto. Si quiere que le tomemos en cuenta para vacantes futuras, renuévelo desde el enlace de este correo. Si no hace nada, borraremos sus datos al vencer.",
            ],
            EmailTemplate::DataRequestAnswered->value => [
                'subject' => 'Respondimos su solicitud sobre sus datos',
                'body' => "Hola, {{candidato}}:\n\n{{empresa}} atendió su solicitud sobre sus datos personales. La respuesta viene en este correo.",
            ],
        ];
    }

    /**
     * The company's notice for its candidates (LFPDPPP 2025, art. 15): who is responsible and how to reach them, what data is
     * asked and that none is sensitive, what for, who else sees it, how long it is kept, and how to exercise the ARCO rights,
     * revoke the consent and learn of changes. The company fills in its address.
     */
    public static function privacyNotice(string $legalName, string $tradeName, ?string $contact): string
    {
        $contact ??= '[escribe aquí el correo de contacto]';

        return <<<TEXT
            Aviso de privacidad para candidatos de {$tradeName}

            Responsable. {$legalName} («{$tradeName}»), con domicilio en [escribe aquí el domicilio de la empresa], es responsable del tratamiento de los datos personales que nos da al postularse. Puede escribirnos a {$contact}.

            Datos que tratamos. Su nombre, correo, teléfono, su currículum y las respuestas a las preguntas de la vacante. No le pedimos datos personales sensibles: ni salud, ni origen, ni religión, ni estado civil, ni fotografía. No incluya esos datos en su currículum.

            Para qué los usamos. Para evaluar su postulación a la vacante y comunicarnos con usted durante el proceso. Solo si usted lo autoriza aparte, los conservamos en nuestra bolsa de talento para tomarle en cuenta en vacantes futuras.

            Si usted lo acepta, usaremos su celular para enviarle por WhatsApp, desde el número de Humetría, avisos de su postulación: novedades, entrevistas y propuestas. Puede retirar este consentimiento en su página de seguimiento o respondiendo STOP.

            Herramientas de apoyo. Si la empresa la usa, una herramienta de inteligencia artificial compara su currículum, sin su nombre ni sus datos de contacto, con los requisitos de la vacante. Una persona revisa siempre esa comparación: ninguna decisión sobre usted se toma de forma automática.

            Quién más los ve. Solo las personas de la empresa que participan en la selección. Humetría guarda los datos por cuenta de la empresa y no los usa para nada más. No transferimos sus datos a terceros.

            Cuánto tiempo los guardamos. Al terminar el proceso, los conservamos durante el plazo que fija la empresa; después los bloqueamos y los borramos, junto con su currículum. Los de la bolsa de talento se guardan mientras dure su autorización.

            Sus derechos. Puede acceder a sus datos, rectificarlos, cancelarlos u oponerse a su uso (derechos ARCO), y revocar su consentimiento, desde el enlace personal que le enviamos por correo o escribiendo a {$contact}. Le respondemos en un plazo máximo de 20 días.

            Cambios a este aviso. Si cambia, lo verá en la página de la vacante antes de postularse, con su número de versión.
            TEXT;
    }
}
