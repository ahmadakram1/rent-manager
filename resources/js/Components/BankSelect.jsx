import PropertySelect from './PropertySelect';

export default function BankSelect({ banks = [], value = '', onChange }) {
    return (
        <PropertySelect
            properties={banks.map((bank) => ({ id: bank, name: bank }))}
            value={value}
            onChange={onChange}
            placeholder="اختر البنك"
            searchPlaceholder="ابحث عن بنك"
        />
    );
}
