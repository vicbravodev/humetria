import Initials from '@/components/humetria/initials';
import type { User } from '@/types';

export function UserInfo({
    user,
    showEmail = false,
}: {
    user: User;
    showEmail?: boolean;
}) {
    return (
        <>
            <Initials name={user.name} />
            <div className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">{user.name}</span>
                {showEmail && (
                    <span className="truncate text-caption text-muted-foreground">
                        {user.email}
                    </span>
                )}
            </div>
        </>
    );
}
