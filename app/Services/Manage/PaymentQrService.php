<?php

namespace App\Services\Manage;

use App\Models\Invoice;
use App\Services\Qr\QrEncoder;
use Illuminate\Support\Str;

/**
 * Mã QR thanh toán cho phiếu thu theo chuẩn VietQR (EMVCo, dịch vụ chuyển nhanh NAPAS 247): app ngân hàng / ví quét xong
 * tự điền sẵn người nhận, số tiền và nội dung chuyển khoản. Sinh cục bộ, không gọi dịch vụ ngoài.
 */
class PaymentQrService
{
    /** AID của NAPAS và dịch vụ chuyển nhanh tới tài khoản / ví. */
    const NAPAS_AID = 'A000000727';

    const SERVICE_ACCOUNT_TRANSFER = 'QRIBFTTA';

    const CURRENCY_VND = '704';

    const COUNTRY_VN = 'VN';

    /** Nội dung chuyển khoản tối đa 25 ký tự để mọi ngân hàng nhận. */
    const MAX_CONTENT_LENGTH = 25;

    /** Đa thức và giá trị đầu của CRC-16/CCITT-FALSE theo chuẩn EMVCo. */
    const CRC_POLYNOMIAL = 0x1021;

    const CRC_INIT = 0xFFFF;

    /**
     * @param PaymentAccountService $accountService
     */
    public function __construct(protected PaymentAccountService $accountService) {}

    /**
     * Thông tin QR của phiếu thu, null nếu không cần (chưa chốt, đã thu đủ, đã hủy) hoặc chưa cài tài khoản nhận tiền.
     * Số tiền trong QR là số còn phải thu.
     *
     * @param Invoice $invoice cần nạp sẵn room
     * @return array{image: string, bank_name: string, account_type: string, account_number: string, account_name: string, amount: int, content: string}|null
     */
    public function forInvoice(Invoice $invoice): ?array
    {
        if ($invoice->status !== 'issued' || $invoice->remaining() <= 0) {
            return null;
        }

        $account = $this->accountService->resolveForProperty($invoice->room->property_id);
        $provider = $account?->provider();
        if (!$account || !$provider) {
            return null;
        }

        $content = $this->transferContent($invoice);

        return [
            'image' => QrEncoder::pngDataUri($this->payload($provider['bin'], $account->account_number, $invoice->remaining(), $content)),
            'bank_name' => $provider['name'],
            'account_type' => $provider['type'],
            'account_number' => $account->account_number,
            'account_name' => $account->account_name,
            'amount' => $invoice->remaining(),
            'content' => $content
        ];
    }

    /**
     * Chuỗi VietQR đầy đủ (kết thúc bằng CRC).
     *
     * @param string $bin mã BIN ngân hàng / ví
     * @param string $accountNumber
     * @param int $amount số tiền VND
     * @param string $content nội dung chuyển khoản (ASCII)
     * @return string
     */
    public function payload(string $bin, string $accountNumber, int $amount, string $content): string
    {
        $receiver = $this->tlv('00', $bin).$this->tlv('01', $accountNumber);
        $merchant = $this->tlv('00', self::NAPAS_AID).$this->tlv('01', $receiver).$this->tlv('02', self::SERVICE_ACCOUNT_TRANSFER);

        $body = $this->tlv('00', '01')
            .$this->tlv('01', '12') // 12 = mã động có sẵn số tiền
            .$this->tlv('38', $merchant)
            .$this->tlv('53', self::CURRENCY_VND)
            .$this->tlv('54', (string) $amount)
            .$this->tlv('58', self::COUNTRY_VN)
            .$this->tlv('62', $this->tlv('08', $content))
            .'6304';

        return $body.$this->crc16($body);
    }

    /**
     * CRC-16/CCITT-FALSE, 4 ký tự hex in hoa.
     *
     * @param string $data
     * @return string
     */
    public function crc16(string $data): string
    {
        $crc = self::CRC_INIT;
        foreach (str_split($data) as $char) {
            $crc ^= ord($char) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ self::CRC_POLYNOMIAL) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Nội dung chuyển khoản: mã phiếu + tên phòng, không dấu, in hoa, ≤ 25 ký tự — mã phiếu để đối chiếu sao kê.
     *
     * @param Invoice $invoice
     * @return string
     */
    public function transferContent(Invoice $invoice): string
    {
        $text = Str::ascii($invoice->code.' '.$invoice->room->name);
        $text = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', str_replace('-', '', $text)));

        return substr(trim($text), 0, self::MAX_CONTENT_LENGTH);
    }

    /**
     * Trường TLV: mã 2 ký tự + độ dài 2 chữ số + giá trị.
     *
     * @param string $tag
     * @param string $value
     * @return string
     */
    private function tlv(string $tag, string $value): string
    {
        return $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }
}
