<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ThemeMapping;
use App\Repository\ThemeMappingRepository;
use App\Service\UniverseResolver;
use App\Service\Universes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ThemeMappingController extends AbstractController
{
    use CurrentUser;

    // ── Public ──────────────────────────────────────────────────────────────

    /** Les dix univers et leurs catégories BGG (les catégories masquées ou inconnues n'y figurent pas). */
    #[Route('/api/theme-mappings', name: 'api_theme_mappings_list', methods: ['GET'])]
    public function list(UniverseResolver $universes): JsonResponse
    {
        return $this->json($universes->catalogue());
    }

    // ── Admin ────────────────────────────────────────────────────────────────

    /** Table complète catégorie BGG => univers, avec la liste fermée des univers pour le formulaire. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/admin/theme-mappings', name: 'api_admin_theme_mappings_index', methods: ['GET'])]
    public function index(ThemeMappingRepository $repo): JsonResponse
    {
        $universes = [];
        foreach (Universes::ALL as $key => $meta) {
            $universes[] = ['key' => $key] + $meta;
        }
        $universes[] = ['key' => Universes::HIDDEN, 'label' => Universes::HIDDEN_LABEL, 'emoji' => ''];

        return $this->json(['universes' => $universes, 'items' => $repo->findAllSorted()]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/admin/theme-mappings', name: 'api_admin_theme_mappings_create', methods: ['POST'])]
    public function create(
        Request $request,
        ThemeMappingRepository $repo,
        EntityManagerInterface $em,
    ): JsonResponse {
        $data = json_decode($request->getContent(), true) ?? [];
        if (empty($data['bggCategory']) || empty($data['themeGroup'])) {
            return $this->json(['error' => 'Champs bggCategory et themeGroup requis.'], 422);
        }
        if (!Universes::isGroup($data['themeGroup'])) {
            return $this->json(['error' => 'Univers inconnu : un des dix univers ou « hidden ».'], 422);
        }

        if ($repo->findOneBy(['bggCategory' => $data['bggCategory']])) {
            return $this->json(['error' => 'Ce mapping existe déjà.'], 409);
        }

        $mapping = (new ThemeMapping())->setBggCategory(trim($data['bggCategory']));
        $this->assignUniverse($mapping, $data['themeGroup']);

        $em->persist($mapping);
        $em->flush();

        return $this->json($mapping, 201);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/admin/theme-mappings/{id}', name: 'api_admin_theme_mappings_update', methods: ['PUT'])]
    public function update(
        int $id,
        Request $request,
        ThemeMappingRepository $repo,
        EntityManagerInterface $em,
    ): JsonResponse {
        $mapping = $repo->find($id);
        if (!$mapping) {
            return $this->json(['error' => 'Mapping introuvable.'], 404);
        }

        $data = json_decode($request->getContent(), true) ?? [];

        if (!empty($data['bggCategory'])) {
            $mapping->setBggCategory(trim($data['bggCategory']));
        }
        if (!empty($data['themeGroup'])) {
            if (!Universes::isGroup($data['themeGroup'])) {
                return $this->json(['error' => 'Univers inconnu : un des dix univers ou « hidden ».'], 422);
            }
            $this->assignUniverse($mapping, $data['themeGroup']);
        }

        $em->flush();

        return $this->json($mapping);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/admin/theme-mappings/{id}', name: 'api_admin_theme_mappings_delete', methods: ['DELETE'])]
    public function delete(
        int $id,
        ThemeMappingRepository $repo,
        EntityManagerInterface $em,
    ): JsonResponse {
        $mapping = $repo->find($id);
        if (!$mapping) {
            return $this->json(['error' => 'Mapping introuvable.'], 404);
        }

        $em->remove($mapping);
        $em->flush();

        return $this->json(null, 204);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/admin/theme-mappings/unmapped', name: 'api_admin_theme_mappings_unmapped', methods: ['GET'])]
    public function unmapped(
        ThemeMappingRepository $repo,
    ): JsonResponse {
        return $this->json($repo->findUnmappedCategories());
    }

    /** Le libellé et l'emoji suivent l'univers : l'admin ne choisit que l'univers. */
    private function assignUniverse(ThemeMapping $mapping, string $group): void
    {
        $meta = Universes::describe($group);
        $mapping->setThemeGroup($group)->setThemeLabel($meta['label'])->setThemeEmoji($meta['emoji']);
    }
}
