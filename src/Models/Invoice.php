<?php

declare(strict_types=1);

namespace Firebed\AadeMyData\Models;

use Firebed\AadeMyData\Actions\GenerateUid;
use Firebed\AadeMyData\Actions\SquashInvoiceRows;
use Firebed\AadeMyData\Actions\SummarizeInvoice;
use Firebed\AadeMyData\Casts\Arr;
use Firebed\AadeMyData\Enums\DigitalGoodsMovement\DeliveryStatus;
use Firebed\AadeMyData\Enums\TransmissionFailure;
use Firebed\AadeMyData\Models\DigitalGoodsMovement\DeliveryLifecycle;
use Firebed\AadeMyData\Models\DigitalGoodsMovement\PackagingDetail;
use Firebed\AadeMyData\Models\DigitalGoodsMovement\PackingsDeclaration;
use Firebed\AadeMyData\Traits\HasFactory;
use Firebed\AadeMyData\Xml\Dom;
use Firebed\AadeMyData\Xml\InvoicesDocWriter;

class Invoice extends Model
{
    use HasExtraFields;
    use HasFactory;

    public const string VERSION = 'v2.0.2';

    protected array $expectedOrder = [
        'uid',
        'mark',
        'cancelledByMark',
        'authenticationCode',
        'transmissionFailure',
        'issuer',
        'counterpart',
        'invoiceHeader',
        'paymentMethods',
        'invoiceDetails',
        'taxesTotals',
        'invoiceSummary',
        'qrCodeUrl',
        'downloadingInvoiceUrl',
        'packingsDeclarations',
        'invoiceDeliveryStatus',
        'deliveryLifecycle',
    ];

    protected function casts(): array
    {
        return [
            'issuer' => Issuer::class,
            'counterpart' => Counterpart::class,
            'invoiceHeader' => InvoiceHeader::class,
            'paymentMethods' => PaymentMethods::class,
            'invoiceDetails' => Arr::of(InvoiceDetails::class),
            'taxesTotals' => TaxesTotals::class,
            'invoiceSummary' => InvoiceSummary::class,
            'packingsDeclarations' => PackingsDeclaration::class,
            'invoiceDeliveryStatus' => DeliveryStatus::class,
            'deliveryLifecycle' => DeliveryLifecycle::class,
        ];
    }

    /**
     * The original invoice rows before squashing.
     *
     * @var InvoiceDetails[]|null
     */
    protected ?array $originalInvoiceRows = null;

    /**
     * Συμπληρώνεται από την Υπηρεσία.
     *
     * @return string|null Αναγνωριστικό Παραστατικού
     */
    public function getUid(): ?string
    {
        return $this->get('uid');
    }

    /**
     * The uid myDATA gives the invoice, computed from the issuer and the header.
     * Null while the issuer VAT number, issue date, invoice type, series or number is missing.
     */
    public function guessUid(): ?string
    {
        $issuer = $this->getIssuer();
        $header = $this->getInvoiceHeader();

        $vatNumber = $issuer?->getVatNumber();
        $issueDate = $header?->getIssueDate();
        $invoiceType = $header?->getInvoiceType();
        $series = $header?->getSeries();
        $number = $header?->getAa();

        if ($vatNumber === null || $issueDate === null || $invoiceType === null || $series === null || $number === null) {
            return null;
        }

        return (new GenerateUid)->handle(
            vatNumber: $vatNumber,
            issueDate: $issueDate,
            branchId: $issuer?->getBranch(),
            invoiceType: $invoiceType,
            series: $series,
            number: $number,
            invoiceVariationType: $header?->getInvoiceVariationType(),
        );
    }

    /**
     * Συμπληρώνεται από την Υπηρεσία.
     *
     * @return string|null Μοναδικός Αριθμός Καταχώρησης Παραστατικού
     */
    public function getMark(): ?string
    {
        return $this->get('mark');
    }

    /**
     * Συμπληρώνεται από την υπηρεσία και εμφανίζεται κατά τη λήψη μόνο εφόσον το εν λόγω παραστατικό έχει ακυρωθεί.
     *
     * @return string|null Μοναδικός Αριθμός Καταχώρησης Ακυρωτικού
     */
    public function getCancelledByMark(): ?string
    {
        return $this->get('cancelledByMark');
    }

    /**
     * Συμπληρώνεται από την Υπηρεσία για την περίπτωση που η αποστολή γίνεται μέσω Παρόχου Ηλεκτρονικής Τιμολόγησης.
     *
     * @return string|null Συμβολοσειρά Αυθεντικοποίησης
     */
    public function getAuthenticationCode(): ?string
    {
        return $this->get('authenticationCode');
    }

    /**
     * @return int|null Κωδικός αδυναμίας επικοινωνίας παρόχου
     */
    public function getTransmissionFailure(): ?int
    {
        return $this->get('transmissionFailure');
    }

    /**
     * <p>Αποδεκτό μόνο στην περίπτωση αποστολής από παρόχους.</p>
     * <ol>Επιτρεπτές τιμές:
     * <li>Στην περίπτωση αδυναμίας επικοινωνίας οντότητας με τον πάροχο κατά την έκδοση / διαβίβαση παραστατικού</li>
     * <li>Στην περίπτωση αδυναμίας επικοινωνίας του παρόχου με το myDATA κατά την έκδοση / διαβίβαση παραστατικού</li>
     * <li>Στην περίπτωση αδυναμίας επικοινωνίας του ERP με το myDATA κατά την έκδοση / διαβίβαση παραστατικού</li>
     * </ol>
     *
     * @param  TransmissionFailure|int|null  $transmissionFailure  Κωδικός αδυναμίας επικοινωνίας παρόχου
     */
    public function setTransmissionFailure(TransmissionFailure|int|null $transmissionFailure): static
    {
        return $this->set('transmissionFailure', $transmissionFailure);
    }

    /**
     * @return Issuer|null Εκδότης Παραστατικού
     */
    public function getIssuer(): ?Issuer
    {
        return $this->get('issuer');
    }

    /**
     * @param  Issuer  $issuer  Εκδότης Παραστατικού
     */
    public function setIssuer(Issuer $issuer): static
    {
        return $this->set('issuer', $issuer);
    }

    /**
     * @return Counterpart|null Λήπτης Παραστατικού
     */
    public function getCounterpart(): ?Counterpart
    {
        return $this->get('counterpart');
    }

    /**
     * @param  Counterpart|null  $counterpart  Λήπτης Παραστατικού
     */
    public function setCounterpart(?Counterpart $counterpart): static
    {
        return $this->set('counterpart', $counterpart);
    }

    /**
     * @return PaymentMethods|null Τρόποι Πληρωμής
     */
    public function getPaymentMethods(): ?PaymentMethods
    {
        return $this->get('paymentMethods');
    }

    /**
     * @param  PaymentMethods|list<PaymentMethodDetail>|null  $paymentMethods  Τρόποι Πληρωμής
     */
    public function setPaymentMethods(PaymentMethods|array|null $paymentMethods): static
    {
        return $this->set('paymentMethods', $paymentMethods);
    }

    public function getTotalPaymentAmount(): float
    {
        return $this->getPaymentMethods()?->getTotalPaymentAmount() ?? 0;
    }

    /**
     * Προσθήκη τρόπου πληρωμής.
     *
     * @param  PaymentMethodDetail  $paymentMethodDetail  Τρόπος Πληρωμής
     */
    public function addPaymentMethod(PaymentMethodDetail $paymentMethodDetail): static
    {
        $paymentMethods = $this->getPaymentMethods() ?? new PaymentMethods;
        $paymentMethods->add($paymentMethodDetail);

        return $this->set('paymentMethods', $paymentMethods);
    }

    /**
     * @return InvoiceHeader|null Επικεφαλίδα Παραστατικού
     */
    public function getInvoiceHeader(): ?InvoiceHeader
    {
        return $this->get('invoiceHeader');
    }

    /**
     * @param  InvoiceHeader  $invoiceHeader  Επικεφαλίδα Παραστατικού
     */
    public function setInvoiceHeader(InvoiceHeader $invoiceHeader): static
    {
        return $this->set('invoiceHeader', $invoiceHeader);
    }

    /**
     * @return InvoiceDetails[]|null Γραμμές Παραστατικού
     */
    public function getInvoiceDetails(): ?array
    {
        return $this->get('invoiceDetails');
    }

    /**
     * Προσθήκη γραμμής παραστατικού.
     *
     * @param  InvoiceDetails  $invoiceDetails  Γραμμή Παραστατικού
     */
    public function addInvoiceDetails(InvoiceDetails $invoiceDetails): static
    {
        return $this->push('invoiceDetails', $invoiceDetails);
    }

    /**
     * @param  InvoiceDetails[]|null  $invoiceDetails  Γραμμές Παραστατικού
     */
    public function setInvoiceDetails(?array $invoiceDetails): static
    {
        return $this->set('invoiceDetails', $invoiceDetails);
    }

    /**
     * @return InvoiceSummary|null Περίληψη Παραστατικού
     */
    public function getInvoiceSummary(): ?InvoiceSummary
    {
        return $this->get('invoiceSummary');
    }

    /**
     * @param  InvoiceSummary  $invoiceSummary  Περίληψη Παραστατικού
     */
    public function setInvoiceSummary(InvoiceSummary $invoiceSummary): static
    {
        return $this->set('invoiceSummary', $invoiceSummary);
    }

    /**
     * "Squashes" similar invoice lines and sums up their values.
     *
     * @param  array{clsLineNumber?: bool, vatAmountTolerance?: float|null}  $options  Squashing options.
     *                                                                                 If 'clsLineNumber' == true the process will add line numbers to classifications.
     *                                                                                 If 'vatAmountTolerance' is set, rows with the same categories are squashed into as many
     *                                                                                 rows as needed to keep each row's vat amount within the tolerance of its net value times
     *                                                                                 its vat rate (myDATA allows 1.00). Null squashes them into a single row.
     */
    public function squashInvoiceRows(array $options = []): static
    {
        $this->originalInvoiceRows = $this->getInvoiceDetails();

        $squash = new SquashInvoiceRows;
        $this->setInvoiceDetails($squash->handle($this->getInvoiceDetails() ?? [], $options));

        return $this;
    }

    /**
     * Restores the original invoice rows before squashing.
     */
    public function unSquashInvoiceRows(): static
    {
        $this->setInvoiceDetails($this->originalInvoiceRows);
        $this->originalInvoiceRows = null;

        return $this;
    }

    /**
     * Whether the invoice rows have been squashed.
     */
    public function isSquashed(): bool
    {
        return ! empty($this->originalInvoiceRows);
    }

    /**
     * @param  array{enableClassificationIds?: bool}  $options
     */
    public function summarizeInvoice(array $options = []): static
    {
        $summary = (new SummarizeInvoice)->handle($this, $options);
        $this->setInvoiceSummary($summary);

        return $this;
    }

    /**
     * Στο στοιχείο taxesTotals θα περιλαμβάνονται φόροι όλων των κατηγοριών, εκτός
     * του ΦΠΑ, οι οποίοι αφορούν όλο το παραστατικό σαν σύνολο. Σε περίπτωση που ο
     * χρήστης κάνει χρήση αυτού του στοιχείου, δε θα μπορεί να εισάγει φόρους εκτός
     * του ΦΠΑ σε κάθε γραμμή του παραστατικού ξεχωριστά.
     *
     * @return TaxesTotals|null Σύνολα Φόρων, null όταν δεν έχουν δηλωθεί
     */
    public function getTaxesTotals(): ?TaxesTotals
    {
        return $this->get('taxesTotals');
    }

    /**
     * Προσθήκη συνόλου φόρων.
     */
    public function addTaxesTotals(TaxTotals $taxTotals): static
    {
        $taxesTotals = $this->getTaxesTotals() ?? new TaxesTotals;
        $taxesTotals->add($taxTotals);

        return $this->set('taxesTotals', $taxesTotals);
    }

    /**
     * @param  TaxesTotals|list<TaxTotals>|null  $taxTotals  Σύνολα Φόρων
     */
    public function setTaxesTotals(TaxesTotals|array|null $taxTotals): static
    {
        return $this->set('taxesTotals', $taxTotals);
    }

    /**
     * Συμπληρώνεται από την Υπηρεσία.
     *
     * Κωδικοποιημένο αλφαριθμητικό για να χρησιμοποιηθεί από τα
     * προγράμματα για τη δημιουργία QR Code τύπου Url.
     *
     * @version 1.0.7
     */
    public function getQrCodeUrl(): ?string
    {
        return $this->get('qrCodeUrl');
    }

    /**
     * URL όπου ο λήπτης του παραστατικού με κλήση αυτού και ορισμό παραμέτρου θα μπορεί να λαμβάνει το παραστατικό
     * Αυτό το url θα πρέπει να χρησιμοποιείται για τη δημιουργία του QR Code που τυπώνεται στα παραστατικά που εκδίδονται μέσω παρόχων
     * Έγκυρο μόνο στην περίπτωση διαβίβασης μέσω κανάλι παρόχου
     *
     * @version 1.0.12
     */
    public function getDownloadingInvoiceUrl(): ?string
    {
        return $this->get('downloadingInvoiceUrl');
    }

    /**
     * @version 1.0.12
     */
    public function setDownloadingInvoiceUrl(string $downloadingInvoiceUrl): static
    {
        return $this->set('downloadingInvoiceUrl', $downloadingInvoiceUrl);
    }

    /**
     * @return PackagingDetail[]|null Δηλώσεις Συσκευασιών Διακίνησης
     *
     * @version 2.0.1
     */
    public function getPackingsDeclarations(): ?array
    {
        return $this->get('packingsDeclarations')?->all();
    }

    /**
     * Έγκυρο μόνο για παραστατικά διακίνησης.
     *
     * @param  PackagingDetail[]|null  $packingsDeclarations  Δηλώσεις Συσκευασιών Διακίνησης
     *
     * @version 2.0.1
     */
    public function setPackingsDeclarations(?array $packingsDeclarations): static
    {
        return $this->set('packingsDeclarations', $packingsDeclarations ?: null);
    }

    /**
     * Προσθήκη Δήλωσης Συσκευασίας Διακίνησης.
     *
     * @param  PackagingDetail  $packagingDetail  Δήλωση Συσκευασίας Διακίνησης
     */
    public function addPackagingDeclaration(PackagingDetail $packagingDetail): static
    {
        $packingsDeclaration = $this->get('packingsDeclarations') ?? new PackingsDeclaration;
        $packingsDeclaration->add($packagingDetail);

        return $this->set('packingsDeclarations', $packingsDeclaration);
    }

    /**
     * Είναι read-only - παρέχεται από το myDATA κατά την ανάκτηση του.
     *
     * @return DeliveryStatus|null Κατάσταση Παραστατικού Δελτίου Διακίνησης
     *
     * @version 2.0.1
     */
    public function getInvoiceDeliveryStatus(): ?DeliveryStatus
    {
        return $this->get('invoiceDeliveryStatus');
    }

    /**
     * Είναι read-only - παρέχεται από το myDATA κατά την ανάκτηση του.
     *
     * @return DeliveryLifecycle|null Το σύνολο των γεγονότων του κύκλου ζωής (lifecycle) του παραστατικού διακίνησης.
     *
     * @version 2.0.1
     */
    public function getDeliveryLifecycle(): ?DeliveryLifecycle
    {
        return $this->get('deliveryLifecycle');
    }

    public function toXml(bool $asInvoicesDoc = false): string
    {
        $writer = new InvoicesDocWriter;
        $fullXml = $writer->asXML(new InvoicesDoc($this));

        if ($asInvoicesDoc) {
            return $fullXml;
        }

        $doc = $writer->getDomDocument();

        return Dom::save($doc, $doc->getElementsByTagName('invoice')->item(0));
    }

    /**
     * Validates the invoice against the myDATA XSD.
     *
     * @return list<array{field: string|null, message: string|null}> The validation errors, empty when the invoice is valid
     */
    public function validate(): array
    {
        return (new InvoicesDocWriter)->validate(new InvoicesDoc($this), 'InvoicesDoc');
    }
}
