import { VaultPanel } from '@/components/clients/VaultPanel';
import AppLayout from '@/layouts/AppLayout';
import type { Options, VaultRow } from '@/types';

interface Props {
    items: VaultRow[];
    categories: Options;
    canManage: boolean;
}

/** Cuentas propias de Laia (redes, hosting, banco, software). Mismo panel que la bóveda de un cliente, sin cliente. */
export default function LaiaVault({ items, categories, canManage }: Props) {
    return (
        <AppLayout title="Cuentas de Laia">
            <VaultPanel baseUrl="/cuentas-laia" items={items} categories={categories} canManage={canManage} emptyText="Todavía no se cargaron cuentas de Laia." />
        </AppLayout>
    );
}
