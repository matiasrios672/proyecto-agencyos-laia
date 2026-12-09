import SettingsForm, { type SettingField } from '@/components/settings/SettingsForm';
import AppLayout from '@/layouts/AppLayout';

export default function Settings({ groups }: { groups: Record<string, SettingField[]> }) {
    return (
        <AppLayout title="Configuración">
            <SettingsForm groups={groups} action="/admin/configuracion">
                <p className="text-sm text-muted-foreground">
                    Infraestructura y marca: correo, contacto, LaiaTime, seguridad y datos bancarios. Los ajustes de mora se editan en{' '}
                    <a href="/cobros/ajustes" className="underline">Cobros</a> y los de captación en{' '}
                    <a href="/leads/ajustes" className="underline">Leads</a>. Estos valores se guardan en la base de datos y se cachean en Redis;
                    los secretos se almacenan cifrados y nunca se muestran de nuevo.
                </p>
            </SettingsForm>
        </AppLayout>
    );
}
