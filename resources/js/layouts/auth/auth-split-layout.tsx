import AppLogoIcon from '@/components/app-logo-icon';
import Clock from '@/components/clock';
import { Link } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

interface AuthLayoutProps {
    title?: string;
    description?: string;
}

export default function AuthSplitLayout({ children, title, description }: PropsWithChildren<AuthLayoutProps>) {
    return (
        <div className="relative grid h-dvh flex-col items-center justify-center px-8 sm:px-0 lg:max-w-none lg:grid-cols-3 lg:px-0">
            <div className="w-full h-full lg:p-8 flex items-center bg-sidebar">
                <div className="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[350px]">
                    <Link href={route('home')} className="relative z-20 flex">
                        <AppLogoIcon className="w-64 h-auto" />
                    </Link>
                    <h2 className='font-semibold'>ERP (Enterprise Resource Planning)</h2>
                    <div className="flex flex-col items-start gap-2 mt-4">
                        <h1 className="text-4xl font-bold">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">{description}</p>
                    </div>
                    {children}
                </div>
            </div>
            <div className="relative hidden h-full flex-col bg-muted p-10 text-white lg:flex dark:border-r lg:col-span-2 bg-cover bg-center bg-[url('/images/bg-login.png')]">
                <div className='absolute inset-0 bg-linear-to-t from-card to-transparent'></div>
                <div className="absolute bottom-28 right-28 z-10">
                    <Clock />
                </div>
            </div>
        </div>
    );
}
