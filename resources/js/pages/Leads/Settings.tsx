import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import SettingsForm, { type SettingField } from '@/components/settings/SettingsForm';
import AppLayout from '@/layouts/AppLayout';

interface Props {
    groups: Record<string, SettingField[]>;
    title: string;
    description: string;
    action: string;
    back: string;
}

export default function ModuleSettings({ groups, title, description, action, back }: Props) {
    return (
        <AppLayout title={title}>
            <SettingsForm groups={groups} action={action}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-muted-foreground">{description}</p>
                    <Link href={back} className="inline-flex items-center gap-1 text-sm underline">
                        <ArrowLeft className="size-3.5" /> Volver
                    </Link>
                </div>
            </SettingsForm>
        </AppLayout>
    );
}
