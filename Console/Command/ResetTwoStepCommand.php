<?php

declare(strict_types=1);

namespace Nebula\Passkey\Console\Command;

use Nebula\Passkey\Model\Authentication\AdminUserLoader;
use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Turn an administrator's second factor off from the shell.
 *
 * WHY THIS EXISTS, AND WHY IT SHIPS IN THE SAME CHANGE AS THE GATE
 *
 * A customer who loses their authenticator can be reset by a merchant from the admin. An
 * administrator has no such backstop: the person who could help them is behind the same gate. Once
 * the gate enforces, the only ways back in are a recovery code and this command, and recovery codes
 * are printed once and lost exactly as often as phones are.
 *
 * So it is not a convenience. It is the reason the gate is safe to enable at all, which is why it
 * is not left for a later change: a gate without a reset is a lockout with extra steps.
 *
 * WHY IT NEEDS NO CONFIRMATION PROMPT
 *
 * Reaching the shell on the server is already a higher privilege than any admin session, so a
 * prompt would guard nothing from anybody who can run it. It would also make the command useless in
 * the situation it exists for, which is a deploy script or a colleague on a phone reading it out.
 *
 * WHAT IT DELIBERATELY DOES NOT DO
 *
 * It does not disable the requirement, only this administrator's enrolment. There is no
 * install-wide off switch here on purpose: "two-step verification is off for everyone" is a
 * decision for configuration, made deliberately, not a side effect of helping one person back in.
 */
class ResetTwoStepCommand extends Command
{
    public function __construct(
        private readonly AdminUserLoader $adminUserLoader,
        private readonly AdminTwoStep $twoStep
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:passkey:reset-two-step')
            ->setDescription("Turn off an admin user's two-step verification, so they can sign in again")
            ->addOption('user', 'u', InputOption::VALUE_REQUIRED, 'Admin username');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = (string) $input->getOption('user');
        if ($username === '') {
            $output->writeln('<error>Option --user is required.</error>');

            return Command::FAILURE;
        }

        $adminUser = $this->adminUserLoader->loadByUsername($username);
        if ($adminUser === null) {
            $output->writeln(sprintf('<error>No admin user named "%s".</error>', $username));

            return Command::FAILURE;
        }

        $adminUserId = (int) $adminUser->getId();

        // Reporting the before state rather than only the after, because "it was already off" and
        // "it was on and is now off" are different answers to the question the operator is really
        // asking, which is whether the second factor is why somebody cannot sign in.
        if (!$this->twoStep->isOn($adminUserId) && !$this->twoStep->isEnrolling($adminUserId)) {
            $output->writeln(
                sprintf('<comment>%s has no two-step verification set up. Nothing to reset.</comment>', $username)
            );

            return Command::SUCCESS;
        }

        $this->twoStep->disable($adminUserId);

        $output->writeln(sprintf('<info>Two-step verification is off for %s.</info>', $username));
        $output->writeln('They can sign in with their password, and set it up again from');
        $output->writeln('System > Permissions > Two-step Verification.');

        return Command::SUCCESS;
    }
}
