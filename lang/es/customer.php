<?php

/* Mensajes automáticos a clientes (textos y correos), en español. Mismas claves que lang/en/customer.php. */
return [
    'hi' => 'Hola :name,',
    'there' => '',

    'payment_receipt' => 'Hola :name, recibimos su pago de $:amount el :date para la cuenta :account. ¡Gracias!',

    'autopay_failed' => 'Hola :name, su pago automático (AutoPay) no se pudo procesar las últimas :count veces que lo intentamos. Su saldo es de $:balance. Pague o actualice su método de pago en Mi Cuenta: :url',

    'renewal' => 'Hola :name, su contrato :plan termina el :date (en :days días).:offer Renueve en Mi Cuenta → Plan y Servicios: :url',
    'renewal_offer' => ' Renueve con :plan a :price¢/kWh (promedio a 1,000 kWh).',

    'move_confirm' => 'Hola :name, recibimos su solicitud. :summary ¿Preguntas? Responda a este correo o llámenos.',
    'move_summary_move' => 'El servicio en :old termina el :stop y empieza en :new el :start.',
    'move_summary_stop' => 'El servicio en :old termina el :stop. Su factura final llegará después.',
    'move_start_soon' => 'Hola :name, su servicio de electricidad en :address empieza el :date (:days). ¿Preguntas? Llame al :phone.',
    'move_end_soon' => 'Hola :name, su servicio de electricidad en :address termina el :date (:days). Su factura final llegará después. ¿Preguntas? Llame al :phone.',
    'in_days' => 'en :days días',
    'tomorrow' => 'mañana',

    'card_expiring' => 'Hola :name, la tarjeta que termina en :last4 con la que paga su factura por AutoPay vence el :expires. Actualícela en Mi Cuenta para que su próximo pago se procese: :url',

    'bill_shock' => 'Aviso, :name: al ritmo en que usa electricidad desde el :since (:per_day kWh al día, comparado con sus :usual_per_day habituales), su próxima factura va en camino a unos $:projected, unos $:over más de lo normal. Vea su consumo diario en Mi Cuenta → Energy Insights.',

    'due_reminder' => 'Hola :name, le recordamos que su factura de $:amount vence el :date. Pague en Mi Cuenta: :url',
    'prepaid_low' => 'Hola :name, su saldo prepagado es de $:funds, unos :days días de electricidad según su consumo reciente. Agregue fondos: :url',
    'low_income_renewal' => 'Hola :name, su descuento para bajos ingresos termina el :date. Para mantenerlo, envíenos prueba de que aún califica (la carta del programa o su tarjeta de beneficios) antes de esa fecha, o llame al :phone.',
    'critical_care_renewal' => 'Hola :name, su certificación de cuidado crítico vence el :date. Para mantenerla, pida a su médico que llene un nuevo formulario de cuidado crítico y envíenoslo antes de esa fecha, o llame al :phone.',
    'ticket_rating' => 'Hola :name, su caso de soporte :number está resuelto. ¿Cómo lo hicimos? Califíquenos aquí: :link',
    'usage_spike' => 'Aviso, :name: el :day usó :kwh kWh, unas :times veces su consumo normal de :usual kWh al día. ¿Algo encendido que no debería? Vea su consumo en Mi Cuenta → Energy Insights.',
    'usage_alert' => 'Aviso, :name: lleva :used kWh este mes y va en camino a unos :projected kWh (su alerta es de :limit kWh). Vea su consumo en Mi Cuenta → Energy Insights; cambie sus alertas en Perfil y Preferencias.',

    'win_back' => 'Hola :name, le extrañamos. :offer:code Vuelva cuando quiera: :url',
    'win_back_code' => ' Use el código :code al inscribirse.',
    'past_due_reminder' => 'Hola :name, su factura de $:amount venció el :due. Su saldo es de $:balance. Pague en Mi Cuenta: :url',
    'past_due_notice' => 'AVISO DE DESCONEXIÓN: :name, la cuenta :account tiene un saldo vencido de $:balance (factura con vencimiento el :due). Pague antes del :date para mantener su servicio. Su servicio puede ser desconectado a partir del :date. Pague: :url o llame al :phone si necesita ayuda, como un arreglo de pago.',
    'past_due_final' => 'Último aviso, :name: su servicio puede ser desconectado a partir del :date si no se paga el saldo vencido de $:balance. Pague ahora: :url o llame al :phone.',
    'budget_alert' => 'Hola :name, su próxima factura va en camino de unos $:projected, más que el presupuesto mensual de $:budget que fijó. Vea su consumo: :url',
    'autopay_nudge' => 'Hola :name, ¡gracias por pagar a tiempo sus últimas :n facturas! Active el pago automático y su factura se paga sola en la fecha de vencimiento: :url',
    'peak_day' => 'Día pico :date, de :from a :until: se espera mucha demanda en la red. Usar menos en ese horario (enfríe antes, use los aparatos grandes después) ayuda a mantener bajos los precios.:extra',
    'peak_day_perks' => ' Los miembros de Peak Perks ganan créditos por reducir su consumo.',
    'outage_text' => 'Aviso de apagón en su zona: :title. :message Consulte el estado: :url',
    'outage_all_clear' => 'Buenas noticias, :name: el apagón en su zona terminó (:title). Si todavía no tiene luz, repórtelo a :utility.',
    'holiday_due' => 'Hola :name, :holiday cae el :hday, así que su factura de $:amount vence el :date. Pague cuando quiera en Mi Cuenta: :url',
    'first_bill' => 'Hola :name, su primera factura está lista: $:amount, vence el :due. Cubre :days días de servicio (:from al :to):partial Vea cada cargo en Mi Cuenta: :url',
    'rate_change' => 'Hola :name, la tarifa de energía de su plan :plan cambia el :date de :old¢ a :new¢ por kWh. Puede cambiar de plan cuando quiera en Mi Cuenta: :url',
    'paperless_confirm' => 'Hola :name, confirme que este es el correo correcto para sus facturas. Haga clic para activar la Factura sin Papel: :url (el enlace funciona por 7 días). Si no lo pidió, puede ignorar este correo.',
    'delivery_change' => 'Hola :name, :utility, la empresa que entrega su electricidad, cambia sus cargos de entrega el :date a :kwh¢ por kWh más $:bill al mes. Estos cargos pasan a su factura. Detalles: :url',
    'credit_offer' => 'Hola :name, su cuenta tiene un crédito de $:amount. ¿Lo quiere de vuelta? Pida un reembolso en Mi Cuenta: :url (o déjelo para pagar facturas futuras).',
    'contact_fix_email' => 'Hola :name, los correos a su dirección registrada están rebotando. Actualícela en Mi Cuenta: :url',
    'first_bill_partial' => ', menos de un mes completo porque empieza el día en que comenzó su servicio, así que es más baja que una factura normal.',
    'first_bill_full' => '.',
    'email_changed' => 'Hola :name, el correo electrónico de su cuenta se cambió a :new. Si usted hizo este cambio, no tiene que hacer nada. Si no fue usted, llámenos de inmediato al :phone.',
    'pay_link' => 'Hola :name, este es su enlace para pagar su factura de :brand ($:balance pendiente): :url',
    'weekly_usage' => 'Hola :name, usó :kwh kWh del :from al :to.:change Vea su consumo diario en Mi Cuenta: :url',
    'weekly_usage_up' => ' Es :pct% más que la semana anterior.',
    'weekly_usage_down' => ' Es :pct% menos que la semana anterior.',
    'shop_cart_link' => 'Hola :name, pusimos :count artículo(s) en su carrito de la tienda de :brand. Inicie sesión en Mi Cuenta para revisar y pagar: :url',
    'shop_cart_reminder' => 'Hola :name, dejó :count artículo(s) en su carrito de la tienda de :brand: :items. Siguen ahí cuando esté listo: :url',
    'shop_arrived' => 'Hola :name, ¿llegó su pedido :order de la tienda de :brand? Sí, llegó: :yes  No, no llegó: :no',
    'callback_fixed' => 'Hola :name, gracias por hablar hoy con :brand. ¿Lo resolvimos? Sí: :yes  No: :no',
];
