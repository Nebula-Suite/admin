<?php

declare(strict_types=1);

namespace Nebula\Passkey\Console\Command;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\Authentication\AdminUserLoader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tell an administrator where to register a passkey, and say how many they already have.
 *
 * What this command deliberately does NOT do is mint a registration challenge. It used to: it
 * called the options generator, took the returned `challengeToken`, and printed
 *
 *     .../nebulapasskey/passkey/index?register=1&token=<token>
 *
 * described as a "direct link". Nothing reads either query parameter. The Index controller renders
 * the management page and ignores them, so the link was the ordinary page URL with two decorative
 * parameters on it, and every run left an unusable challenge row behind to expire.
 *
 * It could not have worked, either. A WebAuthn ceremony has to be started by the browser that will
 * finish it, on the origin it is scoped to; a challenge issued by a CLI process minutes earlier is
 * not something a page can adopt. Registration is a browser flow by construction, so this command's
 * honest job is to point at it.
 */
class RegisterPasskeyCommand extends Command
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly AdminUserLoader $adminUserLoader,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly FrontNameResolver $frontNameResolver
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:passkey:register')
            ->setDescription('Show an admin user where to register a passkey, and how many they have')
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
            $output->writeln(sprintf('<error>Admin user "%s" not found.</error>', $username));
            return Command::FAILURE;
        }

        $registered = $this->credentialRepository->countByAdminUserId((int) $adminUser->getId());

        $baseUrl = rtrim((string) $this->scopeConfig->getValue('web/secure/base_url'), '/');
        $managementUrl = sprintf(
            '%s/%s/nebulapasskey/passkey/index',
            $baseUrl,
            $this->frontNameResolver->getFrontName()
        );

        $output->writeln('');
        $output->writeln(sprintf('<info>Passkeys for admin user "%s": %d registered.</info>', $username, $registered));
        $output->writeln('');
        $output->writeln('A passkey is created by the browser that will use it, so registration');
        $output->writeln('cannot be started from the command line. Sign in with a password, then:');
        $output->writeln('');
        $output->writeln('  <comment>System > My Passkeys</comment>, or go straight to');
        $output->writeln('  <comment>' . $managementUrl . '</comment>');
        $output->writeln('');
        $output->writeln('and press <comment>Add Passkey</comment>.');
        $output->writeln('');

        return Command::SUCCESS;
    }
}
