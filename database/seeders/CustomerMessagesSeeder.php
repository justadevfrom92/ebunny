<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ServiceAddress;
use App\Models\SmsReply;
use App\Models\WinBackOffer;
use Illuminate\Database\Seeder;

/** Sample data (all fictional) for payment receipts, move reminders, expiring cards and Spanish messages. */
class CustomerMessagesSeeder extends Seeder
{
    public function run(): void
    {
        // Sample payments already had their receipts (the receipt job only texts new payments)
        Payment::query()->update(['receipt_sent_at' => now()]);

        // A Spanish-speaking sample customer, with an AutoPay card that runs out within a month and a move-in in 2 days
        $es = Customer::where('account', '!=', '1219000000')->where('status', 'Good - On Flow')->whereNotNull('phone')->orderBy('id')->skip(2)->first();
        if ($es) {
            $es->update(['language' => 'Spanish']);
            PaymentMethod::where('customer_id', $es->id)->update(['autopay' => false]);
            PaymentMethod::create(['customer_id' => $es->id, 'type' => 'Credit Card', 'last4' => '1881', 'expires' => today()->addDays(20)->format('m/Y'),
                'nickname' => 'Tarjeta', 'vendor' => 'Stripe', 'autopay' => true]);
            ServiceAddress::create(['customer_id' => $es->id, 'street' => '418 Sample Ridge Ln', 'city' => 'Houston', 'zip' => '77009', 'ordered_at' => now()->subDays(5),
                'service_start' => today()->addDays(2)]);
        }

        SmsReply::where('name', 'Payment received')->update(['body_es' => 'Hola {first_name}, recibimos su pago. ¡Gracias! Responda aquí si tiene alguna pregunta.']);
        SmsReply::where('name', 'Wrong number')->update(['body_es' => 'Disculpe, parece que enviamos este texto al número equivocado. No volverá a recibir mensajes nuestros en este número.']);
        WinBackOffer::where('days', 60)->update(['offer_es' => 'Si se está instalando en un nuevo hogar, nos encantaría volver a darle servicio. Inscribirse toma solo unos minutos.']);
        WinBackOffer::where('days', 90)->update(['offer_es' => 'Este es nuestro último aviso sobre regresar. Vea los planes de hoy cuando guste.']);
    }
}
